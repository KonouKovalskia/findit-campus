<?php

namespace App\Http\Controllers;

use App\Models\Alert;
use App\Models\Claim;
use App\Models\Report;
use App\Models\ReportMatch;
use App\Models\User;
use App\Services\ClaimFlow;
use App\Services\PhotoService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use RuntimeException;

class ClaimController extends Controller
{
    public function __construct(private ClaimFlow $flow) {}

    public function index()
    {
        session()->reflash();

        return redirect()->route('reports.mine', ['tab' => 'claims']);
    }

    public function create(Request $request, Report $report)
    {
        if ($response = $this->guardCanClaim($report)) {
            return $response;
        }

        $report->load('category', 'campusLocation');

        return view('claims.create', [
            'report' => $report,
            'claim' => new Claim(['lost_report_id' => $request->query('lost')]),
            'myLostReports' => $this->myLostReports(),
        ]);
    }

    public function store(Request $request, Report $report)
    {
        if ($response = $this->guardCanClaim($report)) {
            return $response;
        }

        $validated = $request->validate([
            'secret_answer' => 'required|string|min:5|max:500',
            'proof' => 'required|string|min:20|max:1000',
            'proof_photo' => 'nullable|image|mimes:jpg,jpeg,png,webp|max:'.config('findit.reports.photo_max_kb'),
            'lost_report_id' => 'nullable|integer|in:'.$this->myLostReports()->pluck('id')->implode(','),
        ]);

        unset($validated['proof_photo']);
        $validated['report_id'] = $report->id;
        $validated['user_id'] = Auth::id();
        $claim = DB::transaction(function () use ($request, $report, $validated) {
            User::whereKey(Auth::id())->lockForUpdate()->first();
            $locked = Report::whereKey($report->id)->lockForUpdate()->first();
            if ($response = $this->guardCanClaim($locked)) {
                return $response;
            }

            if ($request->hasFile('proof_photo')) {
                try {
                    $stored = app(PhotoService::class)->store($request->file('proof_photo'), 'local');
                } catch (RuntimeException $e) {
                    throw ValidationException::withMessages(['proof_photo' => 'Foto tidak bisa dibaca. Coba foto lain dalam format JPG atau PNG.']);
                }
                Storage::disk('local')->delete($stored['photo_thumb']);
                $validated['proof_photo'] = $stored['photo'];
            }

            $claim = Claim::create($validated);
            if ($locked->status === 'open') {
                $locked->update(['status' => 'in_claim']);
            }

            return $claim;
        });

        if (! $claim instanceof Claim) {
            return $claim;
        }

        if ($claim->lost_report_id) {
            ReportMatch::where('lost_report_id', $claim->lost_report_id)
                ->where('found_report_id', $report->id)
                ->update(['status' => 'claimed']);
        }

        Alert::send($report->user_id, 'claim_new', 'Ada klaim, cocokkan jawabannya', $report->title, route('claims.show', $claim));

        return redirect()->route('claims.show', $claim);
    }

    public function show(Claim $claim)
    {
        $claim->load('report.campusLocation', 'report.user', 'user', 'lostReport', 'reviewer');
        abort_unless($claim->canBeViewedBy(Auth::user()), 403);

        return view('claims.show', [
            'claim' => $claim,
            'isClaimant' => $claim->user_id === Auth::id(),
            'isFinder' => $claim->report->user_id === Auth::id(),
        ]);
    }

    public function cancel(Claim $claim)
    {
        abort_unless($claim->user_id === Auth::id() && $claim->isActive(), 403);

        $this->flow->cancel($claim);

        return back()->with('success', 'Klaim dibatalkan.');
    }

    public function approve(Request $request, Claim $claim)
    {
        if ($response = $this->authorizeFinder($claim, 'pending')) {
            return $response;
        }
        $validated = $request->validate(['note' => 'nullable|string|max:255']);

        $this->flow->approve($claim, Auth::user(), $validated['note'] ?? null);

        return redirect()->route('claims.show', $claim);
    }

    public function reject(Request $request, Claim $claim)
    {
        if ($response = $this->authorizeFinder($claim, 'pending')) {
            return $response;
        }
        $validated = $request->validate(['note' => 'required|string|min:5|max:255'], [
            'note.required' => 'Alasan penolakan wajib diisi.',
            'note.min' => 'Alasan penolakan minimal 5 karakter.',
        ]);

        $this->flow->reject($claim, Auth::user(), $validated['note']);

        return redirect()->route('claims.show', $claim);
    }

    public function revoke(Request $request, Claim $claim)
    {
        if ($response = $this->authorizeFinder($claim, 'approved')) {
            return $response;
        }
        $validated = $request->validate(['revoke_note' => 'required|string|min:5|max:255'], [
            'revoke_note.required' => 'Alasan pembatalan wajib diisi.',
            'revoke_note.min' => 'Alasan pembatalan minimal 5 karakter.',
        ]);

        $this->flow->revoke($claim, Auth::user(), $validated['revoke_note'], ['approved']);

        return redirect()->route('claims.show', $claim)->with('success', 'Persetujuan dibatalkan. Barang kembali bisa diklaim.');
    }

    private function authorizeFinder(Claim $claim, string $status)
    {
        abort_unless($claim->report->user_id === Auth::id(), 403, 'Hanya penemu barang yang bisa memutuskan klaim ini.');

        if ($claim->status !== $status) {
            return redirect()->route('claims.show', $claim)->with('error', 'Status klaim ini sudah berubah. Periksa lagi sebelum melanjutkan.');
        }

        return null;
    }

    public function returned(Claim $claim)
    {
        $side = match (Auth::id()) {
            $claim->report->user_id => 'finder',
            $claim->user_id => 'claimant',
            default => null,
        };
        abort_unless($side !== null, 403, 'Hanya penemu dan pengklaim yang bisa mengonfirmasi serah terima.');

        if ($claim->status !== 'approved') {
            return redirect()->route('claims.show', $claim)->with('error', 'Klaim ini sudah tidak dalam proses serah terima.');
        }

        $done = $this->flow->confirmHandover($claim, $side);

        return back()->with('success', $done
            ? 'Serah terima tercatat. Laporan ditandai Selesai.'
            : 'Konfirmasimu tersimpan. Serah terima selesai setelah '.($side === 'finder' ? 'pengklaim' : 'penemu').' juga mengonfirmasi.');
    }

    public function proofPhoto(Claim $claim)
    {
        abort_unless($claim->canBeViewedBy(Auth::user()), 403);
        abort_unless($claim->proof_photo && Storage::disk('local')->exists($claim->proof_photo), 404);

        return Storage::disk('local')->response($claim->proof_photo);
    }

    // Aturan B9: hanya barang temuan aktif milik orang lain, satu klaim aktif per barang, maksimal 3 klaim menunggu
    private function guardCanClaim(Report $report)
    {
        $user = Auth::user();

        if (! $report->isFound() || ! $report->isOpen() || $report->is_hidden) {
            return redirect()->route('reports.show', $report)->with('error', 'Laporan ini tidak bisa diklaim.');
        }

        if ($report->user_id === $user->id) {
            return redirect()->route('reports.show', $report)->with('error', 'Kamu tidak bisa mengklaim laporanmu sendiri.');
        }

        $existing = Claim::where('report_id', $report->id)->where('user_id', $user->id)
            ->whereIn('status', ['pending', 'approved'])->first();
        if ($existing) {
            return redirect()->route('claims.show', $existing)->with('error', 'Kamu sudah punya klaim aktif untuk barang ini.');
        }

        // Barang yang klaimnya sudah disetujui sedang menunggu serah terima, jadi tidak menerima klaim baru
        if ($report->claims()->where('status', 'approved')->exists()) {
            return redirect()->route('reports.show', $report)->with('error', 'Barang ini sedang dalam proses serah terima dengan pengklaim lain.');
        }

        // Klaim yang pernah ditolak tidak bisa diulang, supaya ciri rahasia tidak bisa ditebak berkali-kali
        if (Claim::where('report_id', $report->id)->where('user_id', $user->id)->where('status', 'rejected')->get()->contains->blocksReclaim()) {
            return redirect()->route('reports.show', $report)->with('error', 'Klaim kamu untuk barang ini sudah pernah ditolak. Hubungi admin bila ada kekeliruan.');
        }

        $pending = Claim::where('user_id', $user->id)->where('status', 'pending')->count();
        if ($pending >= config('findit.claims.max_pending_per_user')) {
            return redirect()->route('claims.index')->with('error', 'Kamu sudah punya 3 klaim yang menunggu keputusan penemu. Tunggu hasilnya dulu.');
        }

        return null;
    }

    private function myLostReports()
    {
        return Report::where('user_id', Auth::id())
            ->where('type', 'lost')
            ->whereIn('status', ['open', 'in_claim'])
            ->latest()
            ->get();
    }
}
