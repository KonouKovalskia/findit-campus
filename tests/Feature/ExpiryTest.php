<?php

namespace Tests\Feature;

use App\Models\Alert;
use App\Models\Category;
use App\Models\Claim;
use App\Models\Report;
use App\Models\StatusLog;
use App\Models\User;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ExpiryTest extends TestCase
{
    use RefreshDatabase;

    private Category $category;

    protected function setUp(): void
    {
        parent::setUp();
        $this->category = Category::create(['name' => 'Kunci', 'slug' => 'kunci', 'icon' => 'key']);
    }

    private function oldReport(array $override = []): Report
    {
        $report = Report::factory()->create(array_merge(['category_id' => $this->category->id], $override));
        $report->forceFill(['expires_at' => now()->subDay()])->save();

        return $report;
    }

    public function test_laporan_baru_berlaku_30_hari(): void
    {
        $report = Report::factory()->create(['category_id' => $this->category->id]);

        $this->assertTrue($report->fresh()->expires_at->between(now()->addDays(30)->subMinute(), now()->addDays(30)->addMinute()));
    }

    public function test_laporan_lewat_30_hari_kedaluwarsa(): void
    {
        $report = $this->oldReport();
        $fresh = Report::factory()->create(['category_id' => $this->category->id]);

        $this->artisan('reports:expire')->assertSuccessful();

        $this->assertSame('expired', $report->fresh()->status);
        $this->assertSame('open', $fresh->fresh()->status);
        $this->assertDatabaseHas('status_logs', ['kind' => 'report', 'ref_id' => $report->id, 'from' => 'open', 'to' => 'expired', 'reason' => 'Otomatis setelah 30 hari']);
    }

    public function test_kedaluwarsa_membatalkan_klaim_aktif(): void
    {
        $owner = User::factory()->create();
        $report = $this->oldReport(['type' => 'found', 'status' => 'in_claim']);
        $claim = Claim::create(['report_id' => $report->id, 'user_id' => $owner->id, 'secret_answer' => 'Jawaban rahasia', 'proof' => 'Bukti kepemilikan yang cukup panjang.']);

        $this->artisan('reports:expire');

        $this->assertSame('cancelled', $claim->fresh()->status);
        $this->assertSame('expired', $report->fresh()->status);
        $this->assertSame(1, Alert::where('user_id', $owner->id)->count());
    }

    public function test_expire_dua_kali_tidak_dobel(): void
    {
        $owner = User::factory()->create();
        $report = $this->oldReport(['type' => 'found']);
        Claim::create(['report_id' => $report->id, 'user_id' => $owner->id, 'secret_answer' => 'Jawaban rahasia', 'proof' => 'Bukti kepemilikan yang cukup panjang.']);

        $this->artisan('reports:expire');
        $this->artisan('reports:expire');

        $this->assertSame(1, StatusLog::where('kind', 'report')->where('ref_id', $report->id)->where('to', 'expired')->count());
        $this->assertSame(1, Alert::where('user_id', $owner->id)->count());
    }

    public function test_pelapor_bisa_memperpanjang_sekali(): void
    {
        $report = $this->oldReport();
        $this->artisan('reports:expire');

        $this->actingAs($report->user)->post("/reports/{$report->id}/extend")->assertRedirect();

        $report->refresh();
        $this->assertSame('open', $report->status);
        $this->assertTrue($report->expires_at->between(now()->addDays(30)->subMinute(), now()->addDays(30)->addMinute()));
        $this->assertNotNull($report->extended_at);

        $report->forceFill(['status' => 'expired'])->save();
        $this->actingAs($report->user)->post("/reports/{$report->id}/extend")->assertForbidden();
    }

    public function test_bukan_pelapor_tidak_bisa_memperpanjang(): void
    {
        $report = $this->oldReport();
        $this->artisan('reports:expire');

        $this->actingAs(User::factory()->create())->post("/reports/{$report->id}/extend")->assertForbidden();
        $this->assertSame('expired', $report->fresh()->status);
    }

    public function test_jadwal_harian_terdaftar(): void
    {
        $events = collect(app(Schedule::class)->events())->map->command;

        $this->assertTrue($events->contains(fn ($c) => str_contains($c, 'reports:expire')));
    }

    public function test_laporan_lama_saat_migrasi_diberi_tenggang_7_hari(): void
    {
        $old = Report::factory()->create(['category_id' => $this->category->id]);
        $recent = Report::factory()->create(['category_id' => $this->category->id]);
        \Illuminate\Support\Facades\DB::table('reports')->where('id', $old->id)->update(['created_at' => now()->subDays(40)]);
        \Illuminate\Support\Facades\DB::table('reports')->where('id', $recent->id)->update(['created_at' => now()->subDays(5)]);

        $migration = require database_path('migrations/2026_12_11_000002_add_expiry_to_reports_table.php');
        $migration->down();
        $migration->up();

        $this->assertTrue($old->fresh()->expires_at->between(now()->addDays(7)->subMinute(), now()->addDays(7)->addMinute()));
        $this->assertTrue($recent->fresh()->expires_at->between(now()->addDays(25)->subMinute(), now()->addDays(25)->addMinute()));
    }

    public function test_pelapor_diberi_tahu_saat_laporan_kedaluwarsa(): void
    {
        $report = $this->oldReport();

        $this->artisan('reports:expire');

        $this->assertDatabaseHas('alerts', ['user_id' => $report->user_id, 'type' => 'report_expired']);
    }

    public function test_serah_terima_berjalan_tidak_dikedaluwarsakan(): void
    {
        $report = $this->oldReport(['type' => 'found', 'status' => 'in_claim']);
        $claim = Claim::create(['report_id' => $report->id, 'user_id' => User::factory()->create()->id, 'secret_answer' => 'Jawaban rahasia', 'proof' => 'Bukti kepemilikan yang cukup panjang.', 'status' => 'approved', 'finder_confirmed_at' => now()]);

        $this->artisan('reports:expire');

        $this->assertSame('in_claim', $report->fresh()->status);
        $this->assertSame('approved', $claim->fresh()->status);
    }
}
