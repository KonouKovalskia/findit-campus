<?php

namespace Tests\Feature;

use App\Models\Alert;
use App\Models\Category;
use App\Models\Report;
use App\Models\ReportMatch;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ReportTest extends TestCase
{
    use RefreshDatabase;

    private Category $category;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');
        $this->category = Category::create(['name' => 'Kunci', 'slug' => 'kunci', 'icon' => 'key']);
        $this->withSession(['report_captcha' => 7]);
    }

    private function payload(array $override = []): array
    {
        return array_merge([
            'type' => 'lost',
            'title' => 'Kunci motor Honda',
            'category_id' => $this->category->id,
            'description' => 'Kunci motor Honda dengan gantungan boneka pink, hilang di parkiran KU3.',
            'color' => 'Hitam',
            'brand' => 'Honda',
            'event_at' => now()->subHours(3)->format('Y-m-d H:i'),
            'lat' => -6.97295,
            'lng' => 107.62951,
            'captcha' => 7,
        ], $override);
    }

    public function test_peta_global_mengembalikan_json_tanpa_ciri_rahasia(): void
    {
        Report::factory()->found()->create(['category_id' => $this->category->id]);

        $response = $this->getJson('/ajax/map/reports')->assertOk()->assertJsonCount(1, 'data');

        $response->assertJsonStructure(['count', 'data' => [['id', 'type', 'title', 'lat', 'lng', 'thumb', 'url']]]);
        $this->assertStringNotContainsString('loker', $response->getContent());
    }

    public function test_tamu_harus_login_untuk_melapor(): void
    {
        $this->get('/reports/create')->assertRedirect('/login');
    }

    public function test_laporan_hilang_tersimpan(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->post('/reports', $this->payload())->assertRedirect();

        $this->assertDatabaseHas('reports', ['title' => 'Kunci motor Honda', 'type' => 'lost', 'status' => 'open', 'user_id' => $user->id]);
    }

    public function test_laporan_temuan_wajib_foto_dan_ciri_rahasia(): void
    {
        $this->actingAs(User::factory()->create())
            ->from('/reports/create')
            ->post('/reports', $this->payload(['type' => 'found']))
            ->assertSessionHasErrors(['photos', 'secret_detail']);
    }

    public function test_laporan_temuan_dengan_foto_membuat_thumbnail(): void
    {
        $this->actingAs(User::factory()->create())->post('/reports', $this->payload([
            'type' => 'found',
            'photos' => [UploadedFile::fake()->image('kunci.jpg', 900, 600)],
            'secret_detail' => 'Ada kunci loker nomor 17',
        ]))->assertRedirect();

        $report = Report::first();
        $this->assertNotNull($report->photo_thumb);
        Storage::disk('public')->assertExists([$report->photo, $report->photo_thumb]);
        [$w, $h] = getimagesizefromstring(Storage::disk('public')->get($report->photo_thumb));
        $this->assertSame([320, 320], [$w, $h]);
    }

    public function test_titik_di_luar_kampus_ditolak(): void
    {
        $this->actingAs(User::factory()->create())
            ->from('/reports/create')
            ->post('/reports', $this->payload(['lat' => -6.9147, 'lng' => 107.6098])) // pusat kota Bandung
            ->assertSessionHasErrors('lat');

        $this->assertDatabaseCount('reports', 0);
    }

    public function test_waktu_di_masa_depan_ditolak(): void
    {
        $this->actingAs(User::factory()->create())
            ->from('/reports/create')
            ->post('/reports', $this->payload(['event_at' => now()->addDay()->format('Y-m-d H:i')]))
            ->assertSessionHasErrors('event_at');
    }

    public function test_laporan_baru_langsung_dicocokkan_dan_pemilik_diberi_notifikasi(): void
    {
        $owner = User::factory()->create();
        $lost = Report::factory()->create([
            'user_id' => $owner->id,
            'category_id' => $this->category->id,
            'event_at' => now()->subHours(6),
        ]);

        // Penemu melapor barang temuan yang mirip, 60 m dari lokasi hilang
        $this->actingAs(User::factory()->create())->post('/reports', $this->payload([
            'type' => 'found',
            'title' => 'Kunci motor Honda gantungan boneka',
            'lat' => -6.97240,
            'lng' => 107.62951,
            'photos' => [UploadedFile::fake()->image('kunci.jpg')],
            'secret_detail' => 'Ada kunci loker nomor 17',
        ]));

        $match = ReportMatch::where('lost_report_id', $lost->id)->first();
        $this->assertNotNull($match);
        $this->assertGreaterThanOrEqual(60, $match->score);
        $alert = Alert::where('user_id', $owner->id)->where('type', 'match')->first();
        $this->assertNotNull($alert);
        // URL disimpan relatif agar tetap benar di host mana pun (localhost / 127.0.0.1 / IP LAN)
        $this->assertSame("/reports/{$lost->id}#kandidat", $alert->url);
    }

    public function test_jenis_laporan_tidak_bisa_diganti_saat_diubah(): void
    {
        $owner = User::factory()->create();
        $lost = Report::factory()->create(['user_id' => $owner->id, 'category_id' => $this->category->id]);

        // Permintaan mengganti jenis diabaikan; data lain tetap tersimpan
        $this->actingAs($owner)->put("/reports/{$lost->id}", $this->payload([
            'type' => 'found',
            'title' => 'Kunci motor Honda Beat',
        ]))->assertRedirect();

        $lost->refresh();
        $this->assertSame('lost', $lost->type);
        $this->assertSame('Kunci motor Honda Beat', $lost->title);
    }

    public function test_filter_jelajah_yang_tidak_valid_tidak_membuat_error(): void
    {
        $this->get('/reports?q[]=x')->assertRedirect();
        $this->get('/reports?type=semua')->assertRedirect();
        $this->get('/reports?q=dompet&type=found')->assertOk();
    }

    public function test_gambar_berdimensi_terlalu_besar_ditolak(): void
    {
        $this->actingAs(User::factory()->create())
            ->from('/reports/create')
            ->post('/reports', $this->payload([
                'type' => 'found',
                'photos' => [UploadedFile::fake()->image('besar.jpg', 6500, 100)],
                'secret_detail' => 'Ada kunci loker nomor 17',
            ]))
            ->assertSessionHasErrors('photos.0');
    }

    public function test_admin_menampilkan_lagi_laporan_menghitung_ulang_kandidat(): void
    {
        $lost = Report::factory()->create(['category_id' => $this->category->id]);
        $found = Report::factory()->found()->create(['category_id' => $this->category->id, 'is_hidden' => true]);
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)->post("/admin/reports/{$found->id}/toggle-hidden")->assertRedirect();

        $this->assertFalse($found->fresh()->is_hidden);
        $this->assertTrue(ReportMatch::where('lost_report_id', $lost->id)->where('found_report_id', $found->id)->exists());
    }

    public function test_orang_lain_tidak_bisa_mengubah_laporan(): void
    {
        $report = Report::factory()->create(['category_id' => $this->category->id]);

        $this->actingAs(User::factory()->create())
            ->put("/reports/{$report->id}", $this->payload())
            ->assertForbidden();
    }

    public function test_details_kategori_tersimpan(): void
    {
        $elektronik = Category::create(['name' => 'Elektronik', 'slug' => 'elektronik', 'icon' => 'phone']);

        $this->actingAs(User::factory()->create())->post('/reports', $this->payload([
            'category_id' => $elektronik->id,
            'details' => ['model' => 'Redmi Note 13'],
        ]));

        $this->assertSame(['model' => 'Redmi Note 13'], Report::first()->details);
    }

    public function test_details_key_asing_dibuang(): void
    {
        $elektronik = Category::create(['name' => 'Elektronik', 'slug' => 'elektronik', 'icon' => 'phone']);

        $this->actingAs(User::factory()->create())->post('/reports', $this->payload([
            'category_id' => $elektronik->id,
            'details' => ['secret_detail' => 'x', 'model' => 'A'],
        ]));

        $this->assertSame(['model' => 'A'], Report::first()->details);
    }

    public function test_captcha_salah_ditolak(): void
    {
        $this->actingAs(User::factory()->create())
            ->from('/reports/create')
            ->post('/reports', $this->payload(['captcha' => 5]))
            ->assertSessionHasErrors('captcha')
            ->assertSessionHasInput('title', 'Kunci motor Honda');

        $this->assertDatabaseCount('reports', 0);
    }

    public function test_captcha_benar_diterima(): void
    {
        $this->actingAs(User::factory()->create())->post('/reports', $this->payload());

        $this->assertDatabaseCount('reports', 1);
    }

    public function test_captcha_tanpa_soal_ditolak(): void
    {
        $this->flushSession();

        $this->actingAs(User::factory()->create())
            ->post('/reports', $this->payload())
            ->assertSessionHasErrors('captcha');
    }

    public function test_halaman_buat_laporan_menampilkan_soal(): void
    {
        $this->actingAs(User::factory()->create())->get('/reports/create')->assertSee('(cek anti spam)');
    }

    private function foundShort(array $override = []): array
    {
        return $this->payload(array_merge([
            'type' => 'found',
            'title' => '',
            'description' => '',
            'color' => '',
            'brand' => '',
            'photos' => [UploadedFile::fake()->image('kunci.jpg', 900, 600)],
            'secret_detail' => 'Ada kunci loker nomor 17',
        ], $override));
    }

    public function test_laporan_temuan_tanpa_judul_dan_deskripsi_diterima(): void
    {
        $gedung = \App\Models\CampusLocation::create(['name' => 'Gedung Deli (Gedung P)', 'short_name' => 'Gedung P', 'lat' => -6.97295, 'lng' => 107.62951]);

        $this->actingAs(User::factory()->create())
            ->post('/reports', $this->foundShort(['campus_location_id' => $gedung->id]))
            ->assertSessionHasNoErrors();

        $report = Report::first();
        $this->assertSame('Kunci ditemukan di Gedung Deli (Gedung P)', $report->title);
        $this->assertNull($report->description);
    }

    public function test_judul_otomatis_tanpa_gedung(): void
    {
        $this->actingAs(User::factory()->create())->post('/reports', $this->foundShort());

        $this->assertSame('Kunci ditemukan di kampus', Report::first()->title);
    }

    public function test_laporan_hilang_tetap_wajib_judul(): void
    {
        $this->actingAs(User::factory()->create())
            ->from('/reports/create')
            ->post('/reports', $this->payload(['title' => '', 'description' => '']))
            ->assertSessionHasErrors(['title', 'description']);
    }

    public function test_deskripsi_temuan_yang_diisi_tetap_minimal_20(): void
    {
        $this->actingAs(User::factory()->create())
            ->from('/reports/create')
            ->post('/reports', $this->foundShort(['description' => 'pendek']))
            ->assertSessionHasErrors('description');
    }

    public function test_tamu_melihat_sambutan(): void
    {
        $this->get('/')->assertOk()
            ->assertSee('Kehilangan atau menemukan barang di kampus?')
            ->assertSee('/reports/create?type=lost', false)
            ->assertSee('/reports/create?type=found', false);
    }

    public function test_pengguna_login_tidak_melihat_sambutan(): void
    {
        $this->actingAs(User::factory()->create())->get('/')->assertDontSee('Kehilangan atau menemukan barang di kampus?');
    }

    public function test_label_kemiripan(): void
    {
        $this->assertSame('Sangat mirip', (new ReportMatch(['score' => 80]))->strength_label);
        $this->assertSame('Mirip', (new ReportMatch(['score' => 65]))->strength_label);
        $this->assertSame('Mungkin', (new ReportMatch(['score' => 40]))->strength_label);
    }

    public function test_judul_otomatis_ikut_berubah_saat_diedit(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user)->post('/reports', $this->foundShort());
        $report = Report::first();
        $dompet = Category::create(['name' => 'Dompet', 'slug' => 'dompet', 'icon' => 'wallet2']);

        $this->actingAs($user)->put("/reports/{$report->id}", $this->foundShort(['title' => $report->title, 'category_id' => $dompet->id, 'photos' => null]));

        $this->assertSame('Dompet ditemukan di kampus', $report->fresh()->title);
    }

    public function test_judul_buatan_pengguna_tidak_ditimpa_saat_diedit(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user)->post('/reports', $this->foundShort(['title' => 'Kunci motor Beat']));
        $report = Report::first();

        $this->actingAs($user)->put("/reports/{$report->id}", $this->foundShort(['title' => 'Kunci motor Beat', 'photos' => null]));

        $this->assertSame('Kunci motor Beat', $report->fresh()->title);
    }

    public function test_tiga_foto_tersimpan_dan_foto_pertama_jadi_sampul(): void
    {
        $this->actingAs(User::factory()->create())->post('/reports', $this->foundShort([
            'photos' => [UploadedFile::fake()->image('a.jpg'), UploadedFile::fake()->image('b.jpg'), UploadedFile::fake()->image('c.jpg')],
        ]))->assertRedirect();

        $report = Report::first();
        $photos = $report->photos;
        $this->assertCount(3, $photos);
        $this->assertSame([0, 1, 2], $photos->pluck('position')->all());
        $this->assertSame($photos[0]->path, $report->photo);
        $this->assertSame($photos[0]->thumb, $report->photo_thumb);
        $this->get("/reports/{$report->id}")->assertSee($photos[2]->path);
    }

    public function test_empat_foto_ditolak(): void
    {
        $this->actingAs(User::factory()->create())->post('/reports', $this->foundShort([
            'photos' => array_map(fn ($i) => UploadedFile::fake()->image("f{$i}.jpg"), range(1, 4)),
        ]))->assertSessionHasErrors('photos');

        $this->assertDatabaseCount('reports', 0);
    }

    public function test_foto_lebih_dari_2mb_ditolak(): void
    {
        $this->actingAs(User::factory()->create())->post('/reports', $this->foundShort([
            'photos' => [UploadedFile::fake()->image('besar.jpg')->size(2100)],
        ]))->assertSessionHasErrors('photos.0');
    }

    public function test_hapus_laporan_menghapus_semua_file_foto(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user)->post('/reports', $this->foundShort([
            'photos' => [UploadedFile::fake()->image('a.jpg'), UploadedFile::fake()->image('b.jpg')],
        ]));
        $report = Report::first();
        $paths = $report->photos->flatMap(fn ($p) => [$p->path, $p->thumb])->all();

        $this->actingAs($user)->delete("/reports/{$report->id}")->assertRedirect();

        foreach ($paths as $path) {
            Storage::disk('public')->assertMissing($path);
        }
        $this->assertDatabaseCount('report_photos', 0);
    }

    public function test_laporan_temuan_wajib_minimal_satu_foto(): void
    {
        $this->actingAs(User::factory()->create())->post('/reports', $this->foundShort(['photos' => null]))
            ->assertSessionHasErrors('photos');
    }

    public function test_ubah_foto_mengganti_semua_foto_lama(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user)->post('/reports', $this->foundShort([
            'photos' => [UploadedFile::fake()->image('a.jpg'), UploadedFile::fake()->image('b.jpg')],
        ]));
        $report = Report::first();
        $old = $report->photos->pluck('path')->all();

        $this->actingAs($user)->put("/reports/{$report->id}", $this->foundShort(['photos' => [UploadedFile::fake()->image('c.jpg')]]))->assertRedirect();

        $report->refresh();
        $this->assertCount(1, $report->photos);
        $this->assertSame($report->photos[0]->path, $report->photo);
        foreach ($old as $path) {
            Storage::disk('public')->assertMissing($path);
        }
    }

    public function test_waktu_kejadian_lebih_dari_30_hari_ditolak(): void
    {
        $this->actingAs(User::factory()->create())
            ->post('/reports', $this->payload(['event_at' => now()->subDays(31)->format('Y-m-d H:i')]))
            ->assertSessionHasErrors(['event_at' => 'Waktu kejadian paling lama 30 hari yang lalu.']);
    }

    public function test_filter_rentang_tanggal(): void
    {
        $inside = Report::factory()->create(['category_id' => $this->category->id, 'title' => 'Payung biru di KU3', 'event_at' => now()->subDays(5)]);
        $outside = Report::factory()->create(['category_id' => $this->category->id, 'title' => 'Botol minum hijau', 'event_at' => now()->subDays(20)]);

        $this->get('/reports?from='.now()->subDays(7)->toDateString().'&to='.now()->toDateString())
            ->assertOk()->assertSee($inside->title)->assertDontSee($outside->title);

        $this->getJson('/ajax/map/reports?from='.now()->subDays(25)->toDateString().'&to='.now()->subDays(10)->toDateString())
            ->assertOk()->assertJsonFragment(['title' => $outside->title])->assertJsonMissing(['title' => $inside->title]);
    }

    public function test_rentang_tanggal_terbalik_ditolak(): void
    {
        $this->get('/reports?from='.now()->toDateString().'&to='.now()->subDays(3)->toDateString())
            ->assertSessionHasErrors('to');
    }

    public function test_token_berbagi_32_karakter(): void
    {
        $report = Report::factory()->create(['category_id' => $this->category->id]);

        $this->assertSame(32, strlen($report->share_token));
        $this->assertStringEndsWith('/s/'.$report->share_token, $report->share_url);
        $this->get('/s/'.$report->share_token)->assertRedirect(route('reports.show', $report));
    }

    public function test_kode_pendek_lama_tetap_berfungsi(): void
    {
        $report = Report::factory()->create(['category_id' => $this->category->id]);

        $this->get('/r/'.$report->share_code)->assertRedirect(route('reports.show', $report));
    }

    public function test_token_acak_tidak_bisa_ditebak(): void
    {
        Report::factory()->create(['category_id' => $this->category->id]);

        $this->get('/s/'.\Illuminate\Support\Str::random(32))->assertNotFound();
    }

    public function test_captcha_salah_dilaporkan_bersama_error_lain(): void
    {
        $this->actingAs(User::factory()->create())
            ->from('/reports/create')
            ->post('/reports', $this->payload(['captcha' => 5, 'title' => '']))
            ->assertSessionHasErrors(['captcha', 'title']);
    }

    public function test_nomor_identitas_hanya_4_digit(): void
    {
        $kartu = Category::create(['name' => 'Kartu', 'slug' => 'kartu-dokumen', 'icon' => 'person-vcard']);

        $this->actingAs(User::factory()->create())
            ->post('/reports', $this->payload(['category_id' => $kartu->id, 'details' => ['id_number' => '1301234567']]))
            ->assertSessionHasErrors(['details.id_number' => 'Tulis 4 digit terakhir saja.']);
    }

    public function test_ubah_laporan_menjelaskan_foto_lama_diganti(): void
    {
        $user = User::factory()->create();
        $report = Report::factory()->create(['user_id' => $user->id, 'category_id' => $this->category->id]);

        $this->actingAs($user)->get("/reports/{$report->id}/edit")->assertSee('Memilih foto baru akan mengganti semua foto lama.');
    }
}
