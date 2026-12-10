<?php

namespace App\Console\Commands;

use App\Models\Report;
use App\Services\ClaimFlow;
use App\Services\MatchService;
use Illuminate\Console\Command;

class ExpireReports extends Command
{
    protected $signature = 'reports:expire';

    protected $description = 'Ubah laporan yang sudah lewat 30 hari menjadi Kedaluwarsa';

    public function handle(ClaimFlow $flow, MatchService $matcher): int
    {
        $reports = Report::whereIn('status', ['open', 'in_claim'])->where('expires_at', '<=', now())->get();

        foreach ($reports as $report) {
            $flow->cancelForClosedReport($report, 'Laporan kedaluwarsa setelah 30 hari');
            $report->statusReason = 'Otomatis setelah 30 hari';
            $report->update(['status' => 'expired']);
            $matcher->removeSuggestions($report);
        }

        $this->info($reports->count().' laporan kedaluwarsa.');

        return self::SUCCESS;
    }
}
