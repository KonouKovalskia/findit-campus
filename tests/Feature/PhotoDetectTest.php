<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class PhotoDetectTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    protected function setUp(): void
    {
        parent::setUp();
        Category::create(['name' => 'Kunci', 'slug' => 'kunci', 'icon' => 'key']);
        Category::create(['name' => 'Kartu dan Dokumen', 'slug' => 'kartu-dokumen', 'icon' => 'credit-card']);
        config(['findit.ai.gemini.api_key' => 'test-key-rahasia-123']);
        $this->user = User::factory()->create();
    }

    private function fakeGemini(array $data): void
    {
        Http::fake(['generativelanguage.googleapis.com/*' => Http::response([
            'candidates' => [['content' => ['parts' => [['text' => json_encode($data)]]]]],
        ])]);
    }

    private function answer(array $override = []): array
    {
        return array_merge([
            'title' => 'Kunci motor Honda',
            'category_slug' => 'kunci',
            'description' => 'Kunci motor dengan gantungan boneka',
            'color' => 'Hitam',
            'brand' => 'Honda',
            'sensitive' => false,
        ], $override);
    }

    private function detect()
    {
        return $this->actingAs($this->user)
            ->withHeaders(['Accept' => 'application/json'])
            ->post('/ajax/reports/detect', ['photo' => UploadedFile::fake()->image('kunci.jpg', 400, 300)]);
    }

    public function test_deteksi_mengisi_data_dari_foto(): void
    {
        $this->fakeGemini($this->answer());

        $this->detect()->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('data.category_slug', 'kunci')
            ->assertJsonPath('data.title', 'Kunci motor Honda')
            ->assertJsonPath('data.sensitive', false);
    }

    public function test_kategori_di_luar_daftar_jadi_null(): void
    {
        $this->fakeGemini($this->answer(['category_slug' => 'pesawat']));

        $this->detect()->assertOk()->assertJsonPath('ok', true)->assertJsonPath('data.category_slug', null);
    }

    public function test_tanpa_kunci_api_gagal_dengan_pesan(): void
    {
        config(['findit.ai.gemini.api_key' => null]);
        Http::fake();

        $this->detect()->assertOk()->assertJsonPath('ok', false)->assertJsonPath('message', 'Deteksi otomatis gagal, isi manual.');
        Http::assertNothingSent();
    }

    public function test_gemini_error_gagal_dengan_pesan(): void
    {
        Http::fake(['generativelanguage.googleapis.com/*' => Http::response('down', 503)]);

        $this->detect()->assertOk()->assertJsonPath('ok', false)->assertJsonPath('message', 'Deteksi otomatis gagal, isi manual.');
    }

    public function test_jawaban_bukan_json_gagal_dengan_pesan(): void
    {
        Http::fake(['generativelanguage.googleapis.com/*' => Http::response([
            'candidates' => [['content' => ['parts' => [['text' => 'maaf saya tidak tahu']]]]],
        ])]);

        $this->detect()->assertOk()->assertJsonPath('ok', false);
    }

    public function test_foto_kartu_identitas_ditandai(): void
    {
        $this->fakeGemini($this->answer(['category_slug' => 'kartu-dokumen', 'sensitive' => true]));

        $this->detect()->assertOk()->assertJsonPath('data.sensitive', true);
    }

    public function test_batas_10_deteksi_per_jam(): void
    {
        $this->fakeGemini($this->answer());

        for ($i = 0; $i < 10; $i++) {
            $this->detect()->assertOk();
        }
        $this->detect()->assertStatus(429);
    }

    public function test_tamu_tidak_bisa_deteksi(): void
    {
        $this->post('/ajax/reports/detect', ['photo' => UploadedFile::fake()->image('kunci.jpg')])->assertUnauthorized();
    }

    public function test_kunci_api_tidak_pernah_dikirim_ke_browser(): void
    {
        $this->fakeGemini($this->answer());

        $this->assertStringNotContainsString('test-key-rahasia-123', $this->detect()->getContent());
        $this->actingAs($this->user)->get('/reports/create')->assertDontSee('test-key-rahasia-123');
    }

    public function test_foto_dikirim_sebagai_jpeg_baru(): void
    {
        $this->fakeGemini($this->answer());

        $this->actingAs($this->user)->withHeaders(['Accept' => 'application/json'])
            ->post('/ajax/reports/detect', ['photo' => UploadedFile::fake()->image('kunci.png', 400, 300)])
            ->assertOk();

        Http::assertSent(fn ($request) => str_contains($request->body(), '"mimeType":"image\/jpeg"'));
    }

    public function test_form_tanpa_kunci_api_tidak_memanggil_deteksi(): void
    {
        config(['findit.ai.gemini.api_key' => '']);

        $this->actingAs($this->user)->withSession(['report_captcha' => 7])->get('/reports/create')->assertDontSee('data-detect-url', false);
    }
}
