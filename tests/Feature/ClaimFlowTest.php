<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Claim;
use App\Models\Report;
use App\Models\ReportMatch;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ClaimFlowTest extends TestCase
{
    use RefreshDatabase;

    private User $finder;

    private User $owner;

    private User $admin;

    private Report $found;

    protected function setUp(): void
    {
        parent::setUp();
        $category = Category::create(['name' => 'Kunci', 'slug' => 'kunci', 'icon' => 'key']);
        $this->finder = User::factory()->create();
        $this->owner = User::factory()->create();
        $this->admin = User::factory()->admin()->create();
        $this->found = Report::factory()->found()->create(['user_id' => $this->finder->id, 'category_id' => $category->id]);
    }

    private function claimPayload(array $override = []): array
    {
        return array_merge([
            'secret_answer' => 'Ada kunci loker nomor 17',
            'proof' => 'Saya parkir motor di KU3 dan kunci ini milik saya, bisa tunjukkan STNK.',
        ], $override);
    }

    public function test_pemilik_bisa_mengajukan_klaim(): void
    {
        $this->actingAs($this->owner)->post("/reports/{$this->found->id}/claims", $this->claimPayload())->assertRedirect();

        $this->assertDatabaseHas('claims', ['report_id' => $this->found->id, 'user_id' => $this->owner->id, 'status' => 'pending']);
        $this->assertSame('in_claim', $this->found->fresh()->status);
    }

    public function test_tidak_bisa_mengklaim_laporan_sendiri(): void
    {
        $this->actingAs($this->finder)->post("/reports/{$this->found->id}/claims", $this->claimPayload());

        $this->assertDatabaseCount('claims', 0);
    }

    public function test_jawaban_terlalu_pendek_ditolak(): void
    {
        $this->actingAs($this->owner)
            ->from("/reports/{$this->found->id}/claims/create")
            ->post("/reports/{$this->found->id}/claims", $this->claimPayload(['proof' => 'punya saya']))
            ->assertSessionHasErrors('proof');
    }

    public function test_penemu_menyetujui_dan_klaim_lain_otomatis_ditolak(): void
    {
        $other = User::factory()->create();
        $c1 = Claim::create($this->claimPayload(['report_id' => $this->found->id, 'user_id' => $this->owner->id]));
        $c2 = Claim::create($this->claimPayload(['report_id' => $this->found->id, 'user_id' => $other->id]));

        $this->actingAs($this->finder)->post("/claims/{$c1->id}/approve")->assertRedirect();

        $this->assertSame('approved', $c1->fresh()->status);
        $this->assertSame('rejected', $c2->fresh()->status);
    }

    public function test_penolakan_wajib_alasan(): void
    {
        $claim = Claim::create($this->claimPayload(['report_id' => $this->found->id, 'user_id' => $this->owner->id]));

        $this->actingAs($this->finder)->from("/claims/{$claim->id}")
            ->post("/claims/{$claim->id}/reject", ['note' => 'tdk'])
            ->assertSessionHasErrors('note');

        $this->assertSame('pending', $claim->fresh()->status);
    }

    public function test_chat_hanya_terbuka_setelah_disetujui(): void
    {
        $claim = Claim::create($this->claimPayload(['report_id' => $this->found->id, 'user_id' => $this->owner->id]));

        $this->actingAs($this->owner)->postJson("/ajax/claims/{$claim->id}/messages", ['body' => 'Halo'])->assertForbidden();

        $claim->update(['status' => 'approved']);
        $this->actingAs($this->owner)->postJson("/ajax/claims/{$claim->id}/messages", ['body' => 'Halo'])->assertCreated();
        $this->actingAs(User::factory()->create())->getJson("/ajax/claims/{$claim->id}/messages")->assertForbidden();
    }

    public function test_tidak_ada_klaim_baru_saat_barang_sedang_diserahkan(): void
    {
        Claim::create($this->claimPayload(['report_id' => $this->found->id, 'user_id' => $this->owner->id, 'status' => 'approved']));
        $this->found->update(['status' => 'in_claim']);

        $this->actingAs(User::factory()->create())->post("/reports/{$this->found->id}/claims", $this->claimPayload());

        $this->assertSame(1, Claim::where('report_id', $this->found->id)->count());
    }

    public function test_klaim_yang_ditolak_tidak_bisa_diajukan_ulang(): void
    {
        Claim::create($this->claimPayload(['report_id' => $this->found->id, 'user_id' => $this->owner->id, 'status' => 'rejected']));

        $this->actingAs($this->owner)->post("/reports/{$this->found->id}/claims", $this->claimPayload());

        $this->assertSame(0, Claim::where('report_id', $this->found->id)->where('status', 'pending')->count());
    }

    public function test_pelapor_tidak_bisa_menutup_laporan_saat_serah_terima(): void
    {
        $claim = Claim::create($this->claimPayload(['report_id' => $this->found->id, 'user_id' => $this->owner->id, 'status' => 'approved']));
        $this->found->update(['status' => 'in_claim']);

        $this->actingAs($this->finder)->post("/reports/{$this->found->id}/close")->assertSessionHas('error');

        $this->assertSame('in_claim', $this->found->fresh()->status);
        $this->assertSame('approved', $claim->fresh()->status);
    }

    public function test_admin_menutup_laporan_membatalkan_semua_klaim_berjalan(): void
    {
        $approved = Claim::create($this->claimPayload(['report_id' => $this->found->id, 'user_id' => $this->owner->id, 'status' => 'approved']));
        $pending = Claim::create($this->claimPayload(['report_id' => $this->found->id, 'user_id' => User::factory()->create()->id]));

        $this->actingAs($this->admin)->post("/admin/reports/{$this->found->id}/close")->assertRedirect();

        $this->assertSame('closed', $this->found->fresh()->status);
        $this->assertSame('cancelled', $approved->fresh()->status);
        $this->assertSame('cancelled', $pending->fresh()->status);
    }

    public function test_chat_hanya_bisa_dibaca_setelah_barang_diserahkan(): void
    {
        $claim = Claim::create($this->claimPayload(['report_id' => $this->found->id, 'user_id' => $this->owner->id, 'status' => 'returned']));

        $this->actingAs($this->owner)->getJson("/ajax/claims/{$claim->id}/messages")->assertOk();
        $this->actingAs($this->owner)->postJson("/ajax/claims/{$claim->id}/messages", ['body' => 'Halo'])->assertForbidden();
    }

    public function test_admin_tidak_lagi_menyetujui(): void
    {
        $claim = Claim::create($this->claimPayload(['report_id' => $this->found->id, 'user_id' => $this->owner->id]));

        $status = $this->actingAs($this->admin)->post("/admin/claims/{$claim->id}/approve")->status();

        $this->assertContains($status, [404, 405]);
        $this->assertSame('pending', $claim->fresh()->status);
    }

    public function test_bukan_penemu_tidak_bisa_memutuskan(): void
    {
        $claim = Claim::create($this->claimPayload(['report_id' => $this->found->id, 'user_id' => $this->owner->id]));

        foreach ([$this->owner, User::factory()->create(), $this->admin] as $user) {
            $this->actingAs($user)->post("/claims/{$claim->id}/approve")->assertForbidden();
            $this->actingAs($user)->post("/claims/{$claim->id}/reject", ['note' => 'Ciri tidak sesuai'])->assertForbidden();
        }

        $this->assertSame('pending', $claim->fresh()->status);
    }

    public function test_admin_bisa_membatalkan_klaim(): void
    {
        $claim = Claim::create($this->claimPayload(['report_id' => $this->found->id, 'user_id' => $this->owner->id, 'status' => 'approved']));

        $this->actingAs($this->admin)->post("/admin/claims/{$claim->id}/cancel", ['note' => 'Dilaporkan sebagai klaim palsu'])->assertRedirect();

        $this->assertSame('rejected', $claim->fresh()->status);
    }

    public function test_ciri_rahasia_hanya_untuk_penemu(): void
    {
        $claim = Claim::create($this->claimPayload(['report_id' => $this->found->id, 'user_id' => $this->owner->id, 'secret_answer' => 'Gantungan boneka pink']));

        $this->actingAs($this->owner)->get("/claims/{$claim->id}")->assertOk()->assertDontSee($this->found->secret_detail);
        $this->actingAs($this->finder)->get("/claims/{$claim->id}")->assertOk()->assertSee($this->found->secret_detail);
    }

    public function test_klaim_baru_memberi_tahu_penemu_bukan_admin(): void
    {
        $this->actingAs($this->owner)->post("/reports/{$this->found->id}/claims", $this->claimPayload());

        $this->assertDatabaseHas('alerts', ['user_id' => $this->finder->id, 'type' => 'claim_new']);
        $this->assertDatabaseMissing('alerts', ['user_id' => $this->admin->id]);
    }

    public function test_hanya_pemilik_laporan_hilang_yang_bisa_menyembunyikan_kandidat(): void
    {
        $lost = Report::factory()->create(['user_id' => $this->owner->id, 'category_id' => $this->found->category_id]);
        $match = ReportMatch::create([
            'lost_report_id' => $lost->id, 'found_report_id' => $this->found->id,
            'rule_score' => 80, 'score' => 80, 'distance_m' => 50,
        ]);

        $this->actingAs($this->finder)->post("/matches/{$match->id}/dismiss")->assertForbidden();
        $this->assertSame('suggested', $match->fresh()->status);

        $this->actingAs($this->owner)->post("/matches/{$match->id}/dismiss")->assertRedirect();
        $this->assertSame('dismissed', $match->fresh()->status);
    }

    public function test_kandidat_kembali_saat_klaim_dibatalkan_dan_hilang_saat_ditolak(): void
    {
        $lost = Report::factory()->create(['user_id' => $this->owner->id, 'category_id' => $this->found->category_id]);
        $match = ReportMatch::create([
            'lost_report_id' => $lost->id, 'found_report_id' => $this->found->id,
            'rule_score' => 80, 'score' => 80, 'distance_m' => 50,
        ]);

        $this->actingAs($this->owner)->post("/reports/{$this->found->id}/claims", $this->claimPayload(['lost_report_id' => $lost->id]));
        $this->assertSame('claimed', $match->fresh()->status);

        $claim = Claim::where('user_id', $this->owner->id)->first();
        $this->actingAs($this->owner)->post("/claims/{$claim->id}/cancel");
        $this->assertSame('suggested', $match->fresh()->status);

        $this->actingAs($this->owner)->post("/reports/{$this->found->id}/claims", $this->claimPayload(['lost_report_id' => $lost->id]));
        $second = Claim::where('user_id', $this->owner->id)->where('status', 'pending')->first();
        $this->actingAs($this->finder)->post("/claims/{$second->id}/reject", ['note' => 'Ciri yang disebutkan tidak sesuai.']);
        $this->assertSame('dismissed', $match->fresh()->status);
    }

    public function test_persetujuan_kedua_untuk_barang_yang_sama_ditolak(): void
    {
        $c1 = Claim::create($this->claimPayload(['report_id' => $this->found->id, 'user_id' => $this->owner->id]));
        $c2 = Claim::create($this->claimPayload(['report_id' => $this->found->id, 'user_id' => User::factory()->create()->id]));
        $this->found->update(['status' => 'in_claim']);
        $c1->update(['status' => 'approved']);

        $this->actingAs($this->finder)->post("/claims/{$c2->id}/approve")->assertStatus(409);

        $this->assertSame('pending', $c2->fresh()->status);
    }

    public function test_serah_terima_menyelesaikan_laporan_temuan_dan_hilang(): void
    {
        $lost = Report::factory()->create(['user_id' => $this->owner->id, 'category_id' => $this->found->category_id]);
        $claim = Claim::create($this->claimPayload([
            'report_id' => $this->found->id,
            'user_id' => $this->owner->id,
            'lost_report_id' => $lost->id,
            'status' => 'approved',
        ]));

        $this->actingAs($this->finder)->post("/claims/{$claim->id}/returned")->assertRedirect();
        $this->assertSame('approved', $claim->fresh()->status);
        $this->actingAs($this->admin)->post("/claims/{$claim->id}/returned")->assertForbidden();

        $this->actingAs($this->owner)->post("/claims/{$claim->id}/returned")->assertRedirect();

        $this->assertSame('returned', $claim->fresh()->status);
        $this->assertSame('resolved', $this->found->fresh()->status);
        $this->assertSame('resolved', $lost->fresh()->status);
    }

    public function test_tab_klaim_kosong(): void
    {
        $this->actingAs($this->owner)->get('/my/reports?tab=claims')->assertOk()->assertSee('Tidak ada barang yang sedang Anda klaim.');
    }

    public function test_route_klaim_lama_dialihkan(): void
    {
        $this->actingAs($this->owner)->get('/claims')->assertRedirect('/my/reports?tab=claims');
    }

    public function test_setelah_klaim_hanya_satu_pesan(): void
    {
        $response = $this->actingAs($this->owner)->followingRedirects()
            ->post("/reports/{$this->found->id}/claims", $this->claimPayload());

        $response->assertSee('Klaim terkirim. Menunggu penemu mencocokkan jawabanmu.')
            ->assertDontSee('Admin akan mencocokkan')
            ->assertDontSee('flash-success');
    }

    public function test_tab_temuan_menampilkan_klaim_menunggu(): void
    {
        Claim::create($this->claimPayload(['report_id' => $this->found->id, 'user_id' => $this->owner->id]));

        $this->actingAs($this->finder)->get('/my/reports?tab=found')->assertSee('1 klaim menunggu keputusanmu');
    }

    public function test_tab_hilang_tidak_menampilkan_laporan_temuan(): void
    {
        $this->actingAs($this->finder)->get('/my/reports?tab=lost')->assertDontSee($this->found->title);
    }

    public function test_admin_laporan_tanpa_teks_teknis(): void
    {
        $this->actingAs($this->admin)->get('/admin/reports')->assertOk()->assertDontSee('DataTables');
    }

    public function test_menu_admin_klaim_bukan_verifikasi(): void
    {
        $this->actingAs($this->admin)->get('/admin')->assertSee('Pantau Klaim')->assertDontSee('Verifikasi Klaim');
    }

    public function test_filter_klaim_aktif_default(): void
    {
        $this->actingAs($this->admin)->get('/admin/claims')
            ->assertSee('<option value="Menunggu|Disetujui" selected>Aktif</option>', false);
    }

    public function test_hapus_kategori_terpakai_dinonaktifkan(): void
    {
        Report::factory()->count(1)->create(['category_id' => $this->found->category_id]);

        $this->actingAs($this->admin)->get('/admin/categories')
            ->assertSee('Dipakai 2 laporan')
            ->assertDontSee("confirm('Yakin hapus?')", false);
    }

    public function test_konfirmasi_hapus_kategori_menyebut_nama(): void
    {
        Category::create(['name' => 'Payung', 'slug' => 'payung', 'icon' => 'umbrella']);

        $this->actingAs($this->admin)->get('/admin/categories')->assertSee('Hapus kategori Payung?');
    }

    public function test_setelah_penemu_memutuskan_hanya_satu_pesan(): void
    {
        $claim = Claim::create($this->claimPayload(['report_id' => $this->found->id, 'user_id' => $this->owner->id]));

        $this->actingAs($this->finder)->followingRedirects()->post("/claims/{$claim->id}/approve")
            ->assertSee('Klaim disetujui penemu.')
            ->assertDontSee('Chat serah terima sudah terbuka.');
    }

    public function test_tolak_tidak_menimpa_klaim_yang_sudah_disetujui(): void
    {
        $claim = Claim::create($this->claimPayload(['report_id' => $this->found->id, 'user_id' => $this->owner->id]));
        $stale = Claim::find($claim->id);
        $claim->update(['status' => 'approved']);

        $this->expectException(\Symfony\Component\HttpKernel\Exception\HttpException::class);
        try {
            app(\App\Services\ClaimFlow::class)->reject($stale, $this->finder, 'Ciri tidak sesuai');
        } finally {
            $this->assertSame('approved', $claim->fresh()->status);
        }
    }

    public function test_pembatalan_admin_menyembunyikan_kandidat(): void
    {
        $lost = Report::factory()->create(['user_id' => $this->owner->id, 'category_id' => $this->found->category_id]);
        $match = ReportMatch::create(['lost_report_id' => $lost->id, 'found_report_id' => $this->found->id, 'rule_score' => 80, 'score' => 80, 'distance_m' => 50, 'status' => 'claimed']);
        $claim = Claim::create($this->claimPayload(['report_id' => $this->found->id, 'user_id' => $this->owner->id, 'lost_report_id' => $lost->id]));

        $this->actingAs($this->admin)->post("/admin/claims/{$claim->id}/cancel", ['note' => 'Klaim palsu dilaporkan']);

        $this->assertSame('dismissed', $match->fresh()->status);
    }

    public function test_nomor_identitas_tidak_tampil_publik(): void
    {
        $kartu = Category::create(['name' => 'Kartu & Dokumen', 'slug' => 'kartu-dokumen', 'icon' => 'person-vcard']);
        $report = Report::factory()->found()->create(['user_id' => $this->finder->id, 'category_id' => $kartu->id, 'details' => ['owner_name' => 'Budi', 'id_number' => '0042']]);

        $this->get("/reports/{$report->id}")->assertDontSee('Budi')->assertDontSee('0042');
        $this->actingAs($this->finder)->get("/reports/{$report->id}")->assertSee('0042');
    }

    public function test_admin_tidak_bisa_membatalkan_klaim_yang_melibatkan_akunnya(): void
    {
        $claim = Claim::create($this->claimPayload(['report_id' => $this->found->id, 'user_id' => $this->admin->id]));

        $this->actingAs($this->admin)->post("/admin/claims/{$claim->id}/cancel", ['note' => 'Batal sendiri saja'])->assertForbidden();

        $this->assertSame('pending', $claim->fresh()->status);
    }

    public function test_klaim_dengan_bukti_foto(): void
    {
        \Illuminate\Support\Facades\Storage::fake('local');

        $this->actingAs($this->owner)->post("/reports/{$this->found->id}/claims", $this->claimPayload([
            'proof_photo' => \Illuminate\Http\UploadedFile::fake()->image('bukti.jpg'),
        ]))->assertRedirect();

        $claim = Claim::first();
        $this->assertNotNull($claim->proof_photo);
        \Illuminate\Support\Facades\Storage::disk('local')->assertExists($claim->proof_photo);
        $url = route('claims.proofPhoto', $claim);
        $this->actingAs($this->finder)->get("/claims/{$claim->id}")->assertSee($url);
        $this->actingAs($this->admin)->get("/admin/claims/{$claim->id}")->assertSee($url);
        $this->actingAs($this->finder)->get($url)->assertOk();
        $this->actingAs(User::factory()->create())->get($url)->assertForbidden();
    }

    public function test_bukti_foto_klaim_tidak_tampil_ke_publik(): void
    {
        \Illuminate\Support\Facades\Storage::fake('local');
        $this->actingAs($this->owner)->post("/reports/{$this->found->id}/claims", $this->claimPayload([
            'proof_photo' => \Illuminate\Http\UploadedFile::fake()->image('bukti.jpg'),
        ]));
        $claim = Claim::first();
        auth()->logout();

        $this->get("/reports/{$this->found->id}")->assertOk()->assertDontSee($claim->proof_photo);
        $this->actingAs(User::factory()->create())->get("/claims/{$claim->id}")->assertForbidden();
    }

    public function test_bukti_foto_bukan_gambar_ditolak(): void
    {
        $this->actingAs($this->owner)->post("/reports/{$this->found->id}/claims", $this->claimPayload([
            'proof_photo' => \Illuminate\Http\UploadedFile::fake()->create('bukti.pdf', 100, 'application/pdf'),
        ]))->assertSessionHasErrors('proof_photo');
    }

    public function test_penemu_bisa_membatalkan_persetujuan_dan_klaim_lain_bisa_diajukan_ulang(): void
    {
        $other = User::factory()->create();
        $wrong = Claim::create($this->claimPayload(['report_id' => $this->found->id, 'user_id' => $other->id]));
        $real = Claim::create($this->claimPayload(['report_id' => $this->found->id, 'user_id' => $this->owner->id]));
        $this->actingAs($this->finder)->post("/claims/{$wrong->id}/approve");
        $this->assertSame('rejected', $real->fresh()->status);

        $this->actingAs($this->finder)->post("/claims/{$wrong->id}/revoke", ['revoke_note' => 'Tidak bisa menyebut isi dompet'])->assertRedirect();

        $this->assertSame('rejected', $wrong->fresh()->status);
        $this->assertSame('open', $this->found->fresh()->status);
        $this->assertDatabaseHas('status_logs', ['kind' => 'claim', 'ref_id' => $wrong->id, 'from' => 'approved', 'to' => 'rejected', 'reason' => 'Tidak bisa menyebut isi dompet']);

        $this->actingAs($this->owner)->get("/reports/{$this->found->id}")->assertSee('Ajukan Klaim');
        $this->actingAs($this->owner)->post("/reports/{$this->found->id}/claims", $this->claimPayload())->assertRedirect();
        $this->assertSame(1, Claim::where('user_id', $this->owner->id)->where('status', 'pending')->count());

        $this->actingAs($other)->post("/reports/{$this->found->id}/claims", $this->claimPayload());
        $this->assertSame(0, Claim::where('user_id', $other->id)->where('status', 'pending')->count());
    }

    public function test_pembatalan_admin_memberi_tahu_penemu_dan_mencatat_alasan(): void
    {
        $claim = Claim::create($this->claimPayload(['report_id' => $this->found->id, 'user_id' => $this->owner->id, 'status' => 'approved']));

        $this->actingAs($this->admin)->post("/admin/claims/{$claim->id}/cancel", ['note' => 'Dilaporkan sebagai klaim palsu']);

        $this->assertDatabaseHas('alerts', ['user_id' => $this->finder->id, 'title' => 'Admin membatalkan klaim atas barang temuanmu']);
        $this->assertDatabaseHas('status_logs', ['kind' => 'claim', 'ref_id' => $claim->id, 'to' => 'rejected', 'user_id' => $this->admin->id, 'reason' => 'Dilaporkan sebagai klaim palsu']);
    }

    public function test_pengklaim_bisa_mundur_setelah_disetujui(): void
    {
        $claim = Claim::create($this->claimPayload(['report_id' => $this->found->id, 'user_id' => $this->owner->id, 'status' => 'approved']));
        $this->found->update(['status' => 'in_claim']);

        $this->actingAs($this->owner)->post("/claims/{$claim->id}/cancel")->assertRedirect();

        $this->assertSame('cancelled', $claim->fresh()->status);
        $this->assertSame('open', $this->found->fresh()->status);
        $this->assertDatabaseHas('alerts', ['user_id' => $this->finder->id, 'title' => 'Pengklaim membatalkan klaimnya']);
    }

    public function test_keputusan_dari_tab_kedua_dialihkan_dengan_pesan(): void
    {
        $claim = Claim::create($this->claimPayload(['report_id' => $this->found->id, 'user_id' => $this->owner->id]));
        $this->actingAs($this->finder)->post("/claims/{$claim->id}/approve");

        $this->actingAs($this->finder)->post("/claims/{$claim->id}/reject", ['note' => 'Ciri tidak sesuai'])
            ->assertRedirect("/claims/{$claim->id}")
            ->assertSessionHas('error');

        $this->assertSame('approved', $claim->fresh()->status);
    }

    public function test_konfirmasi_serah_terima_memberi_tahu_pihak_lain(): void
    {
        $claim = Claim::create($this->claimPayload(['report_id' => $this->found->id, 'user_id' => $this->owner->id, 'status' => 'approved']));

        $this->actingAs($this->owner)->post("/claims/{$claim->id}/returned")->assertSessionHas('success');

        $this->assertNotNull($claim->fresh()->claimant_confirmed_at);
        $this->assertSame('approved', $claim->fresh()->status);
        $this->assertDatabaseHas('alerts', ['user_id' => $this->finder->id, 'title' => 'Pengklaim sudah menerima barang']);
        $this->actingAs($this->finder)->get("/claims/{$claim->id}")->assertSee('Saya sudah menyerahkan barang');
    }

    public function test_orang_lain_tidak_bisa_membuka_bukti_foto_tanpa_login(): void
    {
        \Illuminate\Support\Facades\Storage::fake('local');
        $this->actingAs($this->owner)->post("/reports/{$this->found->id}/claims", $this->claimPayload([
            'proof_photo' => \Illuminate\Http\UploadedFile::fake()->image('bukti.jpg'),
        ]));
        auth()->logout();

        $this->get(route('claims.proofPhoto', Claim::first()))->assertRedirect('/login');
    }

    public function test_penemu_tidak_bisa_membatalkan_setelah_pengklaim_menerima(): void
    {
        $claim = Claim::create($this->claimPayload(['report_id' => $this->found->id, 'user_id' => $this->owner->id, 'status' => 'approved', 'claimant_confirmed_at' => now()]));

        $this->actingAs($this->finder)->post("/claims/{$claim->id}/revoke", ['revoke_note' => 'Salah pilih pengklaim'])->assertStatus(409);

        $this->assertSame('approved', $claim->fresh()->status);
    }

    public function test_pengklaim_tidak_bisa_mundur_setelah_barang_diserahkan(): void
    {
        $claim = Claim::create($this->claimPayload(['report_id' => $this->found->id, 'user_id' => $this->owner->id, 'status' => 'approved', 'finder_confirmed_at' => now()]));
        $this->found->update(['status' => 'in_claim']);

        $this->actingAs($this->owner)->get("/claims/{$claim->id}")->assertDontSee('Batalkan klaim');
        $this->actingAs($this->owner)->post("/claims/{$claim->id}/cancel")->assertStatus(409);

        $this->assertSame('approved', $claim->fresh()->status);
        $this->assertSame('in_claim', $this->found->fresh()->status);
    }

    public function test_serah_terima_ditolak_bila_laporan_sudah_ditutup(): void
    {
        $claim = Claim::create($this->claimPayload(['report_id' => $this->found->id, 'user_id' => $this->owner->id, 'status' => 'approved', 'finder_confirmed_at' => now()]));
        $this->found->update(['status' => 'closed']);

        $this->actingAs($this->owner)->post("/claims/{$claim->id}/returned")->assertStatus(409);

        $this->assertSame('closed', $this->found->fresh()->status);
        $this->assertNull($claim->fresh()->returned_at);
    }

    public function test_klaim_pada_laporan_tersembunyi_tidak_bisa_disetujui(): void
    {
        $claim = Claim::create($this->claimPayload(['report_id' => $this->found->id, 'user_id' => $this->owner->id]));
        $this->found->update(['is_hidden' => true]);

        $this->actingAs($this->finder)->post("/claims/{$claim->id}/approve")->assertStatus(409);

        $this->assertSame('pending', $claim->fresh()->status);
    }

    public function test_alasan_tolak_yang_sama_dengan_teks_otomatis_tetap_memblokir(): void
    {
        $claim = Claim::create($this->claimPayload(['report_id' => $this->found->id, 'user_id' => $this->owner->id]));
        $this->actingAs($this->finder)->post("/claims/{$claim->id}/reject", ['note' => Claim::AUTO_REJECT_NOTE]);

        $this->actingAs($this->owner)->post("/reports/{$this->found->id}/claims", $this->claimPayload());

        $this->assertSame(1, Claim::where('user_id', $this->owner->id)->count());
    }

    public function test_tutup_laporan_mengembalikan_kandidat_yang_diklaim(): void
    {
        $lost = Report::factory()->create(['user_id' => $this->owner->id, 'category_id' => $this->found->category_id]);
        ReportMatch::create(['lost_report_id' => $lost->id, 'found_report_id' => $this->found->id, 'rule_score' => 80, 'score' => 80, 'distance_m' => 50, 'status' => 'claimed']);
        Claim::create($this->claimPayload(['report_id' => $this->found->id, 'user_id' => $this->owner->id, 'lost_report_id' => $lost->id]));

        $this->actingAs($this->finder)->post("/reports/{$this->found->id}/close");

        $this->assertDatabaseMissing('report_matches', ['lost_report_id' => $lost->id, 'status' => 'claimed']);
    }

    public function test_pemilik_hilang_melihat_serah_terima_berjalan(): void
    {
        $lost = Report::factory()->create(['user_id' => $this->owner->id, 'category_id' => $this->found->category_id]);
        Claim::create($this->claimPayload(['report_id' => $this->found->id, 'user_id' => $this->owner->id, 'lost_report_id' => $lost->id, 'status' => 'approved']));

        $this->actingAs($this->owner)->get('/my/reports?tab=claims')->assertSee('Serah terima berjalan');
        $this->actingAs($this->owner)->get('/my/reports?tab=lost')->assertSee('Serah terima berjalan');
    }

    public function test_tolak_otomatis_menyebut_alasan(): void
    {
        $other = User::factory()->create();
        $c1 = Claim::create($this->claimPayload(['report_id' => $this->found->id, 'user_id' => $this->owner->id]));
        Claim::create($this->claimPayload(['report_id' => $this->found->id, 'user_id' => $other->id]));

        $this->actingAs($this->finder)->post("/claims/{$c1->id}/approve");

        $this->assertDatabaseHas('alerts', ['user_id' => $other->id, 'body' => Claim::AUTO_REJECT_NOTE.' ('.$this->found->title.')']);
    }

    public function test_batal_sendiri_tidak_tampil_sebagai_ditolak_penemu(): void
    {
        $claim = Claim::create($this->claimPayload(['report_id' => $this->found->id, 'user_id' => $this->owner->id]));
        $this->actingAs($this->owner)->post("/claims/{$claim->id}/cancel");

        $this->actingAs($this->owner)->get("/claims/{$claim->id}")->assertDontSee('step fail', false);
    }

    public function test_admin_hanya_membaca_chat(): void
    {
        $claim = Claim::create($this->claimPayload(['report_id' => $this->found->id, 'user_id' => $this->owner->id, 'status' => 'approved']));

        $this->actingAs($this->admin)->get("/claims/{$claim->id}")->assertDontSee('id="chat-form"', false)->assertSee('Kelola klaim ini di halaman admin');
        $this->actingAs($this->admin)->postJson(route('ajax.messages.store', $claim), ['body' => 'Halo'])->assertForbidden();
        $this->actingAs($this->owner)->postJson(route('ajax.messages.store', $claim), ['body' => 'Halo'])->assertCreated();
    }

    public function test_nama_pemilik_tidak_ikut_dicocokkan(): void
    {
        $this->found->update(['details' => ['owner_name' => 'Budi', 'id_number' => '0042', 'color_detail' => 'Gantungan merah']]);

        $tokens = app(\App\Services\MatchService::class)->tokens($this->found->fresh());

        $this->assertNotContains('budi', $tokens);
        $this->assertNotContains('0042', $tokens);
    }
}
