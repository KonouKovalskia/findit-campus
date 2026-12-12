<?php

namespace App\Console\Commands;

use App\Models\Alert;
use App\Models\Report;
use App\Services\ClaimFlow;
use App\Services\MatchService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class ExpireReports extends Command
{
    protected $signature = 'reports:expire';

    protected $description = 'Ubah laporan yang sudah lewat 30 hari menjadi Kedaluwarsa';

    public function handle(ClaimFlow $flow, MatchService $matcher): int
    {
        $ids = Report::whereIn('status', ['open', 'in_claim'])->where('expires_at', '<=', now())->pluck('id');
        $count = 0;

        foreach ($ids as $id) {
            $report = DB::transaction(function () use ($id, $flow) {
                $report = Report::whereKey($id)->lockForUpdate()->first();
                if (! $report->isOpen() || $report->expires_at->isFuture() || $report->claims()->where('status', 'approved')->exists()) {
                    return null;
                }

                $flow->cancelForClosedReport($report, 'Laporan kedaluwarsa setelah 30 hari');
                $report->statusReason = 'Otomatis setelah 30 hari';
                $report->update(['status' => 'expired']);

                return $report;
            });

            if (! $report) {
                continue;
            }

            $matcher->removeSuggestions($report);
            Alert::send($report->user_id, 'report_expired', 'Laporanmu kedaluwarsa', '"'.$report->title.'" sudah 30 hari aktif. Perpanjang 30 hari lagi bila belum selesai.', route('reports.show', $report));
            $count++;
        }

        $this->info($count.' laporan kedaluwarsa.');

        return self::SUCCESS;
    }
}
