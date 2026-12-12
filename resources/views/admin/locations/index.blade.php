@extends('layouts.admin')

@section('title', 'Gedung')

@section('admin_content')
<div class="d-flex justify-content-between align-items-end mb-3">
    <div>
        <h1 class="page-title">Gedung</h1>
        <p class="page-sub mb-0">Gedung muncul di pilihan lokasi form laporan dan filter peta.</p>
    </div>
    <a href="{{ route('admin.locations.create') }}" class="btn btn-brand">Tambah</a>
</div>

<div class="section-card">
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0">
            <thead>
                <tr>
                    <th>Nama</th>
                    <th>Nama singkat</th>
                    <th>Koordinat</th>
                    <th>Jumlah laporan</th>
                    <th class="text-end">Aksi</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($locations as $location)
                    <tr>
                        <td class="fw-semibold">{{ $location->name }}</td>
                        <td>{{ $location->short_name }}</td>
                        <td class="text-muted small">{{ number_format($location->lat, 5) }}, {{ number_format($location->lng, 5) }}</td>
                        <td>{{ $location->reports_count }}</td>
                        <td class="text-end">
                            <a href="{{ route('admin.locations.edit', $location->id) }}" class="btn btn-sm btn-outline-ink">Edit</a>
                            @if ($location->reports_count > 0)
                                <button class="btn btn-sm btn-outline-secondary" disabled title="Gedung yang dipakai laporan tidak bisa dihapus">Dipakai {{ $location->reports_count }} laporan</button>
                            @else
                                <form method="POST" action="{{ route('admin.locations.destroy', $location->id) }}" style="display:inline" data-confirm="Hapus gedung {{ $location->name }}?">
                                    @csrf
                                    @method('DELETE')
                                    <button class="btn btn-sm btn-outline-danger">Hapus</button>
                                </form>
                            @endif
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
</div>
@endsection
