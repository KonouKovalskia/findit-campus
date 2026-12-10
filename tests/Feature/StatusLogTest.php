<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Claim;
use App\Models\Report;
use App\Models\StatusLog;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class StatusLogTest extends TestCase
{
    use RefreshDatabase;

    public function test_laporan_baru_tercatat(): void
    {
        $user = User::factory()->create();
        $category = Category::create(['name' => 'Kunci', 'slug' => 'kunci', 'icon' => 'key']);
        $campus = config('findit.campus');

        $this->withSession(['report_captcha' => 7])->actingAs($user)->post('/reports', [
            'type' => 'lost',
            'title' => 'Kunci motor hilang',
            'category_id' => $category->id,
            'description' => 'Kunci motor Honda dengan gantungan biru hilang di parkiran.',
            'event_at' => now()->subHour()->format('Y-m-d H:i'),
            'lat' => $campus['lat'],
            'lng' => $campus['lng'],
            'captcha' => 7,
        ])->assertRedirect();

        $report = Report::first();
        $this->assertDatabaseHas('status_logs', ['kind' => 'report', 'ref_id' => $report->id, 'from' => null, 'to' => 'open', 'user_id' => $user->id]);
    }

    public function test_persetujuan_klaim_tercatat(): void
    {
        $finder = User::factory()->create();
        $owner = User::factory()->create();
        $category = Category::create(['name' => 'Kunci', 'slug' => 'kunci', 'icon' => 'key']);
        $report = Report::factory()->found()->create(['user_id' => $finder->id, 'category_id' => $category->id]);
        $claim = Claim::create(['report_id' => $report->id, 'user_id' => $owner->id, 'secret_answer' => 'Jawaban rahasia', 'proof' => 'Bukti kepemilikan yang cukup panjang.']);
        $report->update(['status' => 'open']);

        $this->actingAs($finder)->post("/claims/{$claim->id}/approve")->assertRedirect();

        $this->assertDatabaseHas('status_logs', ['kind' => 'claim', 'ref_id' => $claim->id, 'from' => 'pending', 'to' => 'approved', 'user_id' => $finder->id]);
        $this->assertDatabaseHas('status_logs', ['kind' => 'report', 'ref_id' => $report->id, 'from' => 'open', 'to' => 'in_claim', 'user_id' => $finder->id]);
    }

    public function test_penutupan_admin_tercatat_dengan_alasan(): void
    {
        $admin = User::factory()->admin()->create();
        $category = Category::create(['name' => 'Kunci', 'slug' => 'kunci', 'icon' => 'key']);
        $report = Report::factory()->create(['category_id' => $category->id]);

        $this->actingAs($admin)->post("/admin/reports/{$report->id}/close")->assertRedirect();

        $this->assertDatabaseHas('status_logs', ['kind' => 'report', 'ref_id' => $report->id, 'from' => 'open', 'to' => 'closed', 'user_id' => $admin->id, 'reason' => 'Laporan ditutup admin.']);
    }
}
