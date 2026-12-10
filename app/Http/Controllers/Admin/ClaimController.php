<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Alert;
use App\Models\Claim;
use App\Services\ClaimFlow;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class ClaimController extends Controller
{
    public function __construct(private ClaimFlow $flow) {}

    public function index()
    {
        return view('admin.claims.index');
    }

    // Sumber data JSON untuk DataTables
    public function data()
    {
        $claims = Claim::with('report', 'user')->latest()->get();

        return response()->json([
            'data' => $claims->map(fn (Claim $c) => [
                'id' => $c->id,
                'thumb' => $c->report->thumb_url,
                'item' => $c->report->title,
                'claimant' => $c->user->name,
                'nim' => $c->user->nim,
                'status' => $c->status,
                'status_label' => $c->status_label,
                'created_at' => $c->created_at->format('Y-m-d H:i'),
                'url' => route('admin.claims.show', $c),
            ]),
        ], 200);
    }

    // Halaman tinjau: jawaban pengklaim dibandingkan dengan ciri rahasia dari penemu
    public function show(Claim $claim)
    {
        $claim->load('report.user', 'report.category', 'report.campusLocation', 'user', 'lostReport', 'reviewer');

        $history = Claim::where('user_id', $claim->user_id)
            ->where('id', '!=', $claim->id)
            ->selectRaw('status, count(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status');

        return view('admin.claims.show', compact('claim', 'history'));
    }

    public function cancel(Request $request, Claim $claim)
    {
        abort_unless(in_array($claim->status, ['pending', 'approved']), 403, 'Klaim ini sudah selesai.');
        abort_if(in_array(Auth::id(), [$claim->user_id, $claim->report->user_id]), 403, 'Klaim ini melibatkan akunmu, minta admin lain untuk membatalkan.');
        $validated = $request->validate(['note' => 'required|string|min:5|max:255'], [
            'note.required' => 'Alasan pembatalan wajib diisi.',
        ]);

        $this->flow->cancel($claim, true);
        $claim->update(['admin_note' => $validated['note'], 'reviewed_by' => Auth::id(), 'reviewed_at' => now()]);
        Alert::send($claim->user_id, 'claim_update', 'Klaim kamu dibatalkan admin', $validated['note'], route('claims.show', $claim));

        return redirect()->route('admin.claims.show', $claim)->with('success', 'Klaim dibatalkan dan pengklaim sudah diberi tahu.');
    }
}
