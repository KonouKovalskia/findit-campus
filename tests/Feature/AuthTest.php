<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class AuthTest extends TestCase
{
    use RefreshDatabase;

    public function test_mahasiswa_bisa_daftar_dengan_email_kampus(): void
    {
        $response = $this->post('/register', [
            'name' => 'Rani Putri',
            'nim' => '103032400999',
            'email' => 'rani.putri@student.telkomuniversity.ac.id',
            'password' => 'rahasia123',
            'password_confirmation' => 'rahasia123',
        ]);

        $response->assertRedirect(route('map'));
        $this->assertAuthenticated();
        $this->assertTrue(Hash::check('rahasia123', User::first()->password));
    }

    public function test_halaman_daftar_menampilkan_contoh_email_kampus(): void
    {
        // Mencegah kesalahan Blade "@{{" yang membuat kode tercetak mentah di placeholder
        $this->get('/register')
            ->assertOk()
            ->assertSee('placeholder="nama@student.telkomuniversity.ac.id"', false)
            ->assertDontSee('$domains', false);
    }

    public function test_email_selain_kampus_ditolak(): void
    {
        $response = $this->from('/register')->post('/register', [
            'name' => 'Orang Luar',
            'nim' => '123456789',
            'email' => 'orang@gmail.com',
            'password' => 'rahasia123',
            'password_confirmation' => 'rahasia123',
        ]);

        $response->assertSessionHasErrors('email');
        $this->assertGuest();
    }

    public function test_login_dengan_auth_attempt(): void
    {
        $user = User::factory()->create(['password' => Hash::make('findit123')]);

        $this->post('/login', ['email' => $user->email, 'password' => 'findit123'])
            ->assertRedirect(route('map'));

        $this->assertAuthenticatedAs($user);
    }

    public function test_sandi_salah_ditolak(): void
    {
        $user = User::factory()->create(['password' => Hash::make('findit123')]);

        $this->from('/login')->post('/login', ['email' => $user->email, 'password' => 'salah-sandi'])
            ->assertSessionHasErrors('email');

        $this->assertGuest();
    }

    public function test_akun_nonaktif_tidak_bisa_masuk(): void
    {
        $user = User::factory()->create(['password' => Hash::make('findit123'), 'is_active' => false]);

        $this->from('/login')->post('/login', ['email' => $user->email, 'password' => 'findit123'])
            ->assertSessionHasErrors('email');

        $this->assertGuest();
    }

    public function test_akun_yang_dinonaktifkan_langsung_keluar(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user)->get('/my/reports')->assertOk();

        $user->update(['is_active' => false]);

        $this->get('/my/reports')->assertRedirect(route('login'));
        $this->assertGuest();
    }

    public function test_kategori_dengan_slug_bentrok_ditolak_dengan_pesan(): void
    {
        Category::create(['name' => 'Kartu & Dokumen', 'slug' => 'kartu-dokumen', 'icon' => 'person-vcard']);

        $this->actingAs(User::factory()->admin()->create())
            ->from('/admin/categories/create')
            ->post('/admin/categories', ['name' => 'Kartu Dokumen', 'icon' => 'person-vcard'])
            ->assertSessionHasErrors('slug');
    }

    public function test_halaman_admin_khusus_admin(): void
    {
        $this->actingAs(User::factory()->create())->get('/admin')->assertForbidden();
        $this->actingAs(User::factory()->admin()->create())->get('/admin')->assertOk();
    }

    public function test_login_dikunci_15_menit_setelah_5_gagal(): void
    {
        $user = User::factory()->create(['email' => 'budi@student.telkomuniversity.ac.id', 'password' => Hash::make('rahasia123')]);

        for ($i = 0; $i < 5; $i++) {
            $this->post('/login', ['email' => $user->email, 'password' => 'salah'])->assertSessionHasErrors('email');
        }

        $this->post('/login', ['email' => $user->email, 'password' => 'rahasia123'])
            ->assertSessionHasErrors(['email' => 'Terlalu banyak percobaan. Coba lagi dalam 15 menit.']);
        $this->assertGuest();

        $this->travel(16)->minutes();
        $this->post('/login', ['email' => $user->email, 'password' => 'rahasia123'])->assertRedirect();
        $this->assertAuthenticatedAs($user);
    }

    public function test_login_berhasil_mereset_hitungan_gagal(): void
    {
        $user = User::factory()->create(['password' => Hash::make('rahasia123')]);

        for ($i = 0; $i < 4; $i++) {
            $this->post('/login', ['email' => $user->email, 'password' => 'salah']);
        }
        $this->post('/login', ['email' => $user->email, 'password' => 'rahasia123']);
        $this->post('/logout');

        for ($i = 0; $i < 4; $i++) {
            $this->post('/login', ['email' => $user->email, 'password' => 'salah']);
        }
        $this->post('/login', ['email' => $user->email, 'password' => 'rahasia123']);
        $this->assertAuthenticatedAs($user);
    }

    public function test_satu_ip_tidak_bisa_mencoba_banyak_akun_tanpa_batas(): void
    {
        for ($i = 0; $i < 20; $i++) {
            $this->post('/login', ['email' => "orang{$i}@student.telkomuniversity.ac.id", 'password' => 'salah']);
        }

        $this->post('/login', ['email' => 'orang99@student.telkomuniversity.ac.id', 'password' => 'salah'])->assertSessionHasErrors(['email' => 'Terlalu banyak percobaan masuk. Coba lagi dalam 1 menit.']);
    }

    public function test_pesan_kunci_login_menyebut_sisa_menit(): void
    {
        $user = User::factory()->create(['password' => Hash::make('rahasia123')]);
        for ($i = 0; $i < 5; $i++) {
            $this->post('/login', ['email' => $user->email, 'password' => 'salah']);
        }

        $this->travel(10)->minutes();

        $this->post('/login', ['email' => $user->email, 'password' => 'rahasia123'])
            ->assertSessionHasErrors(['email' => 'Terlalu banyak percobaan. Coba lagi dalam 5 menit.']);
    }
}
