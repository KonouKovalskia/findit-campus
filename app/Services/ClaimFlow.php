<?php

namespace App\Services;

use App\Models\Alert;
use App\Models\Claim;
use App\Models\Report;
use App\Models\ReportMatch;
use App\Models\User;
use Closure;
use Illuminate\Support\Facades\DB;

// Aturan perpindahan status klaim (PRD bagian 5.3) dipakai oleh controller pengguna dan admin
class ClaimFlow
{
    public function __construct(private MatchService $matcher) {}

    public function approve(Claim $claim, User $decider, ?string $note = null): void
    {
        // Dikunci dalam transaksi supaya dua admin yang menyetujui bersamaan tidak menghasilkan dua klaim disetujui
        DB::transaction(function () use ($claim, $decider, $note) {
            $report = Report::whereKey($claim->report_id)->lockForUpdate()->first();
            $claim->refresh();

            if ($claim->status !== 'pending' || ! $report->isOpen() || $report->is_hidden) {
                abort(409, 'Klaim ini sudah diputuskan atau laporannya sudah tidak aktif.');
            }
            if ($report->claims()->where('status', 'approved')->exists()) {
                abort(409, 'Barang ini sudah punya klaim yang disetujui.');
            }

            $claim->statusReason = $note;
            $claim->update([
                'status' => 'approved',
                'admin_note' => $note,
                'reviewed_by' => $decider->id,
                'reviewed_at' => now(),
            ]);

            // Klaim lain yang masih menunggu untuk barang yang sama otomatis ditolak (aturan B10)
            $others = Claim::where('report_id', $claim->report_id)
                ->where('id', '!=', $claim->id)
                ->where('status', 'pending')
                ->get();

            foreach ($others as $other) {
                $other->statusReason = Claim::AUTO_REJECT_NOTE;
                $other->update([
                    'status' => 'rejected',
                    'admin_note' => Claim::AUTO_REJECT_NOTE,
                    'auto_rejected' => true,
                    'reviewed_by' => $decider->id,
                    'reviewed_at' => now(),
                ]);
                Alert::send($other->user_id, 'claim_update', 'Klaim kamu ditolak', Claim::AUTO_REJECT_NOTE.' ('.$report->title.')', route('claims.show', $other));
            }

            $report->update(['status' => 'in_claim']);
        });

        Alert::send($claim->user_id, 'claim_update', 'Klaim kamu disetujui', 'Atur serah terima "'.$claim->report->title.'" lewat chat.', route('claims.show', $claim));
    }

    public function reject(Claim $claim, User $decider, string $note): void
    {
        $this->move($claim, ['pending'], [
            'status' => 'rejected',
            'admin_note' => $note,
            'reviewed_by' => $decider->id,
            'reviewed_at' => now(),
        ], $note);

        // Barang ini terbukti bukan milik pengklaim, jadi kandidatnya tidak ditampilkan lagi
        $this->setMatchStatus($claim, 'dismissed');

        Alert::send($claim->user_id, 'claim_update', 'Klaim kamu ditolak', $note, route('claims.show', $claim));
    }

    public function revoke(Claim $claim, User $by, string $note, array $from): void
    {
        $who = $by->id === $claim->report->user_id ? 'penemu' : 'admin';

        $this->move($claim, $from, [
            'status' => 'rejected',
            'admin_note' => $note,
            'reviewed_by' => $by->id,
            'reviewed_at' => now(),
        ], $note, fn (Claim $c) => abort_if($who === 'penemu' && $c->claimant_confirmed_at, 409, 'Pengklaim sudah mengonfirmasi menerima barang, jadi persetujuan tidak bisa dibatalkan.'));

        $this->setMatchStatus($claim, 'dismissed');

        Alert::send($claim->user_id, 'claim_update', 'Klaim kamu dibatalkan '.$who, $note, route('claims.show', $claim));
        if ($who === 'admin') {
            Alert::send($claim->report->user_id, 'claim_update', 'Admin membatalkan klaim atas barang temuanmu', $note, route('claims.show', $claim));
        }
    }

    public function cancel(Claim $claim): void
    {
        $this->move($claim, ['pending', 'approved'], ['status' => 'cancelled'], null, fn (Claim $c) => abort_if($c->finder_confirmed_at, 409, 'Penemu sudah menyerahkan barangnya. Konfirmasi penerimaan di halaman klaim.'));
        // Klaim dibatalkan pengklaim sendiri: kandidatnya dikembalikan ke daftar
        $this->setMatchStatus($claim, 'suggested');
        Alert::send($claim->report->user_id, 'claim_update', 'Pengklaim membatalkan klaimnya', $claim->report->title, route('claims.show', $claim));
    }

    public function confirmHandover(Claim $claim, string $side): bool
    {
        return DB::transaction(function () use ($claim, $side) {
            $report = Report::whereKey($claim->report_id)->lockForUpdate()->first();
            $claim->refresh();
            abort_unless($claim->status === 'approved' && $report->isOpen(), 409, 'Klaim ini sudah tidak dalam proses serah terima.');

            $column = $side === 'finder' ? 'finder_confirmed_at' : 'claimant_confirmed_at';
            $claim->update([$column => $claim->{$column} ?? now()]);

            if ($claim->finder_confirmed_at && $claim->claimant_confirmed_at) {
                $this->markReturned($claim);

                return true;
            }

            $side === 'finder'
                ? Alert::send($claim->user_id, 'claim_update', 'Penemu sudah menyerahkan barang', 'Konfirmasi juga bila "'.$claim->report->title.'" sudah kamu terima.', route('claims.show', $claim))
                : Alert::send($claim->report->user_id, 'claim_update', 'Pengklaim sudah menerima barang', 'Konfirmasi juga supaya "'.$claim->report->title.'" ditandai Selesai.', route('claims.show', $claim));

            return false;
        });
    }

    private function move(Claim $claim, array $from, array $changes, ?string $reason = null, ?Closure $check = null): void
    {
        DB::transaction(function () use ($claim, $from, $changes, $reason, $check) {
            $report = Report::whereKey($claim->report_id)->lockForUpdate()->first();
            $claim->refresh();
            abort_unless(in_array($claim->status, $from), 409, 'Klaim ini sudah diputuskan atau sudah selesai.');
            if ($check) {
                $check($claim);
            }

            $claim->statusReason = $reason;
            $claim->update($changes);
            $this->syncReportStatus($report);
        });
    }

    private function setMatchStatus(Claim $claim, string $status): void
    {
        if ($claim->lost_report_id) {
            ReportMatch::where('lost_report_id', $claim->lost_report_id)
                ->where('found_report_id', $claim->report_id)
                ->where('status', 'claimed')
                ->update(['status' => $status]);
        }
    }

    // Serah terima selesai: laporan temuan dan laporan hilang terkait menjadi Selesai
    public function markReturned(Claim $claim): void
    {
        $claim->update(['status' => 'returned', 'returned_at' => now()]);

        $claim->report->update(['status' => 'resolved']);
        $this->matcher->removeSuggestions($claim->report);

        if ($claim->lostReport) {
            $claim->lostReport->update(['status' => 'resolved']);
            $this->matcher->removeSuggestions($claim->lostReport);

            ReportMatch::where('lost_report_id', $claim->lost_report_id)
                ->where('found_report_id', $claim->report_id)
                ->update(['status' => 'claimed']);
        }

        Alert::send($claim->user_id, 'claim_update', 'Barang sudah diserahkan', 'Terima kasih sudah memakai FindIt Campus.', route('claims.show', $claim));
        Alert::send($claim->report->user_id, 'claim_update', 'Serah terima tercatat selesai', 'Terima kasih sudah membantu mengembalikan barang.', route('claims.show', $claim));
    }

    // Laporan ditutup: klaim yang masih berjalan dibatalkan dan pengklaimnya diberi tahu
    public function cancelForClosedReport(Report $report, string $note): void
    {
        $claims = $report->claims()->whereIn('status', ['pending', 'approved'])->get();

        foreach ($claims as $claim) {
            $claim->statusReason = $note;
            $claim->update(['status' => 'cancelled', 'admin_note' => $note]);
            $this->setMatchStatus($claim, 'suggested');
            Alert::send($claim->user_id, 'claim_update', 'Klaim kamu dibatalkan', $note.' ('.$report->title.')', route('claims.show', $claim));
        }
    }

    public function closeReport(Report $report, string $reason, bool $refuseDuringHandover): bool
    {
        return DB::transaction(function () use ($report, $reason, $refuseDuringHandover) {
            $locked = Report::whereKey($report->id)->lockForUpdate()->first();
            abort_unless($locked->isOpen(), 403, 'Laporan ini sudah tidak aktif.');
            if ($refuseDuringHandover && $locked->claims()->where('status', 'approved')->exists()) {
                return false;
            }

            $locked->statusReason = $reason;
            $locked->update(['status' => 'closed']);
            $this->cancelForClosedReport($locked, $reason);
            $this->matcher->removeSuggestions($locked);

            return true;
        });
    }

    // Laporan kembali Aktif bila tidak ada lagi klaim yang menunggu atau disetujui
    public function syncReportStatus(Report $report): void
    {
        $report->refresh();
        if (! in_array($report->status, ['open', 'in_claim'])) {
            return;
        }

        $hasActive = $report->claims()->whereIn('status', ['pending', 'approved'])->exists();
        $report->update(['status' => $hasActive ? 'in_claim' : 'open']);
    }
}
