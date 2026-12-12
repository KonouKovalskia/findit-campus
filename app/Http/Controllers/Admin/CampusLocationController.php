<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\CampusLocation;
use App\Services\MatchService;
use Illuminate\Http\Request;

class CampusLocationController extends Controller
{
    public function index()
    {
        $locations = CampusLocation::withCount('reports')->orderBy('name')->get();

        return view('admin.locations.index', ['locations' => $locations]);
    }

    public function create()
    {
        return view('admin.locations.form', [
            'title' => 'Tambah',
            'location' => new CampusLocation,
            'route' => route('admin.locations.store'),
            'method' => 'POST',
            'campus' => config('findit.campus'),
        ]);
    }

    public function store(Request $request)
    {
        CampusLocation::create($this->validateLocation($request));

        return redirect()->route('admin.locations.index')->with('success', 'Gedung berhasil ditambahkan');
    }

    public function edit(CampusLocation $location)
    {
        return view('admin.locations.form', [
            'title' => 'Edit',
            'location' => $location,
            'route' => route('admin.locations.update', $location),
            'method' => 'PUT',
            'campus' => config('findit.campus'),
        ]);
    }

    public function update(Request $request, CampusLocation $location)
    {
        $location->update($this->validateLocation($request, $location));

        return redirect()->route('admin.locations.index')->with('success', 'Gedung berhasil diperbarui');
    }

    public function destroy(CampusLocation $location)
    {
        if ($location->reports()->exists()) {
            return back()->with('error', 'Gedung yang sudah dipakai laporan tidak bisa dihapus.');
        }

        $location->delete();

        return redirect()->route('admin.locations.index')->with('success', 'Gedung berhasil dihapus');
    }

    private function validateLocation(Request $request, ?CampusLocation $location = null): array
    {
        $validated = $request->validate([
            'name' => 'required|string|min:3|max:80|unique:campus_locations,name'.($location ? ','.$location->id : ''),
            'short_name' => 'required|string|max:20',
            'lat' => 'required|numeric|between:-90,90',
            'lng' => 'required|numeric|between:-180,180',
        ], [
            'lat.required' => 'Tentukan titik gedung di peta.',
            'lng.required' => 'Tentukan titik gedung di peta.',
        ]);

        $campus = config('findit.campus');
        $distance = MatchService::distanceMeters($campus['lat'], $campus['lng'], (float) $validated['lat'], (float) $validated['lng']);
        if ($distance > $campus['radius_m']) {
            back()->withInput()->withErrors(['lat' => 'Titik gedung harus berada di area kampus Telkom University.'])->throwResponse();
        }

        return $validated;
    }
}
