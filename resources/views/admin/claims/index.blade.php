@extends('layouts.admin')

@section('title', 'Pantau Klaim')

@section('admin_content')
<h1 class="page-title">Pantau klaim</h1>
<p class="page-sub">Penemu memutuskan klaim. Batalkan klaim bila ada laporan penyalahgunaan.</p>

<div class="section-card">
    <div class="d-flex gap-2 mb-3">
        <select class="form-select form-select-sm w-auto" id="filter-claim-status" aria-label="Filter status">
            <option value="Menunggu|Disetujui" selected>Aktif</option>
            <option>Menunggu</option>
            <option value="">Semua status</option>
            <option>Disetujui</option>
            <option>Ditolak</option>
            <option>Diserahkan</option>
            <option>Dibatalkan</option>
        </select>
    </div>
    <div class="table-responsive">
        <table id="claims-table" class="table table-hover w-100" data-url="{{ route('admin.claims.data') }}">
            <thead>
                <tr>
                    <th>Barang</th>
                    <th>Pengklaim</th>
                    <th>NIM</th>
                    <th>Status</th>
                    <th>Diajukan</th>
                    <th class="text-end">Aksi</th>
                </tr>
            </thead>
        </table>
    </div>
</div>
@endsection
