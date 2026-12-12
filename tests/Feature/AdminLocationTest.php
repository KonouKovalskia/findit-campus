<?php

namespace Tests\Feature;

use App\Models\CampusLocation;
use App\Models\Category;
use App\Models\Report;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminLocationTest extends TestCase
{
    use RefreshDatabase;

    private function payload(array $override = []): array
    {
        $campus = config('findit.campus');

        return array_merge(['name' => 'Gedung Kuliah Umum 4', 'short_name' => 'KU4', 'lat' => $campus['lat'], 'lng' => $campus['lng']], $override);
    }

    public function test_admin_menambah_gedung(): void
    {
        $this->actingAs(User::factory()->admin()->create())->post('/admin/locations', $this->payload())
            ->assertRedirect('/admin/locations');

        $this->assertDatabaseHas('campus_locations', ['name' => 'Gedung Kuliah Umum 4', 'short_name' => 'KU4']);
    }

    public function test_admin_mengubah_gedung(): void
    {
        $location = CampusLocation::create($this->payload());

        $this->actingAs(User::factory()->admin()->create())->put("/admin/locations/{$location->id}", $this->payload(['short_name' => 'GKU4']))
            ->assertRedirect('/admin/locations');

        $this->assertSame('GKU4', $location->fresh()->short_name);
    }

    public function test_gedung_di_luar_area_kampus_ditolak(): void
    {
        $this->actingAs(User::factory()->admin()->create())->post('/admin/locations', $this->payload(['lat' => -6.2, 'lng' => 106.8]))
            ->assertSessionHasErrors('lat');

        $this->assertDatabaseCount('campus_locations', 0);
    }

    public function test_gedung_dipakai_laporan_tidak_bisa_dihapus(): void
    {
        $location = CampusLocation::create($this->payload());
        $category = Category::create(['name' => 'Kunci', 'slug' => 'kunci', 'icon' => 'key']);
        Report::factory()->create(['category_id' => $category->id, 'campus_location_id' => $location->id]);

        $this->actingAs(User::factory()->admin()->create())->delete("/admin/locations/{$location->id}");

        $this->assertDatabaseHas('campus_locations', ['id' => $location->id]);
    }

    public function test_gedung_tanpa_laporan_bisa_dihapus(): void
    {
        $location = CampusLocation::create($this->payload());

        $this->actingAs(User::factory()->admin()->create())->delete("/admin/locations/{$location->id}")->assertRedirect('/admin/locations');

        $this->assertDatabaseMissing('campus_locations', ['id' => $location->id]);
    }

    public function test_mahasiswa_tidak_bisa_kelola_gedung(): void
    {
        $this->actingAs(User::factory()->create())->get('/admin/locations')->assertForbidden();
        $this->actingAs(User::factory()->create())->post('/admin/locations', $this->payload())->assertForbidden();
    }
}
