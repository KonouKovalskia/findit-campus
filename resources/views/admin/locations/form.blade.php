@extends('layouts.admin')

@section('title', $title . ' Gedung')

@section('admin_styles')
    <link rel="stylesheet" href="{{ asset('vendor/leaflet/leaflet.css') }}">
@endsection

@section('admin_content')
<div class="row">
    <div class="col-lg-7">
        <h1 class="page-title mb-3">Form {{ $title }} Gedung</h1>
        <form class="section-card" method="POST" action="{{ $route }}">
            @csrf
            @if ($method === 'PUT')
                @method('PUT')
            @endif
            <div class="mb-3">
                <label for="name" class="form-label required">Nama</label>
                <input type="text" name="name" id="name" class="form-control @error('name') is-invalid @enderror" value="{{ old('name', $location->name) }}" placeholder="Gedung Kuliah Umum 3">
                @error('name')
                    <div class="invalid-feedback">{{ $message }}</div>
                @enderror
            </div>
            <div class="mb-3">
                <label for="short_name" class="form-label required">Nama singkat</label>
                <input type="text" name="short_name" id="short_name" class="form-control @error('short_name') is-invalid @enderror" value="{{ old('short_name', $location->short_name) }}" placeholder="KU3">
                @error('short_name')
                    <div class="invalid-feedback">{{ $message }}</div>
                @enderror
            </div>
            <div class="mb-4">
                <span class="form-label required d-block">Titik gedung</span>
                <div class="mini-map" id="pick-map" style="height: 280px"></div>
                <div class="small-caption mt-2">Klik peta atau geser pin. Titik: <span id="coord-text">{{ old('lat', $location->lat) ? old('lat', $location->lat).', '.old('lng', $location->lng) : 'belum dipilih' }}</span></div>
                <input type="hidden" name="lat" id="lat" value="{{ old('lat', $location->lat) }}">
                <input type="hidden" name="lng" id="lng" value="{{ old('lng', $location->lng) }}">
                @error('lat')
                    <div class="invalid-feedback d-block">{{ $message }}</div>
                @enderror
            </div>
            <div class="form-actions">
                <a href="{{ route('admin.locations.index') }}" class="btn btn-outline-ink">Batal</a>
                <button type="submit" class="btn btn-brand">Simpan</button>
            </div>
        </form>
    </div>
</div>
@endsection

@section('admin_scripts')
    <script src="{{ asset('vendor/leaflet/leaflet.js') }}"></script>
    <script>
        window.FINDIT_PICKER = {
            center: [{{ $campus['lat'] }}, {{ $campus['lng'] }}],
            radius: {{ $campus['radius_m'] }},
        };
    </script>
    <script src="{{ asset('js/location-form.js') }}"></script>
@endsection
