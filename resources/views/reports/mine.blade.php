@extends('layouts.app')

@section('title', 'Laporan Saya')

@section('content')
@php
    $tabs = [
        'lost' => ['icon' => 'search', 'label' => 'Barang Hilang', 'count' => $lost->count()],
        'found' => ['icon' => 'check-circle', 'label' => 'Barang Temuan', 'count' => $found->count()],
        'claims' => ['icon' => 'patch-check', 'label' => 'Klaim Saya', 'count' => $claims->count()],
    ];
    $emptyText = [
        'lost' => 'Kamu belum melaporkan barang hilang.',
        'found' => 'Kamu belum melaporkan barang temuan.',
    ];
@endphp

<div class="d-flex flex-wrap justify-content-between align-items-end gap-2 mb-4">
    <div>
        <h1 class="page-title">Laporan saya</h1>
        <p class="page-sub mb-0">Barang yang kamu cari, barang yang kamu temukan, dan klaim yang kamu ajukan.</p>
    </div>
    <a href="{{ route('reports.create') }}" class="btn btn-brand"><i class="bi bi-plus-lg me-1"></i>Laporkan</a>
</div>

<nav class="nav nav-pills gap-2 mb-3" aria-label="Jenis laporan">
    @foreach ($tabs as $key => $item)
        <a href="{{ route('reports.mine', ['tab' => $key]) }}" class="btn btn-sm {{ $tab === $key ? 'btn-ink active' : 'btn-outline-ink' }}" @if ($tab === $key) aria-current="page" @endif>
            <i class="bi bi-{{ $item['icon'] }} me-1"></i>{{ $item['label'] }} ({{ $item['count'] }})
        </a>
    @endforeach
</nav>

@if ($tab === 'claims')
    <div class="section-card">
        @forelse ($claims as $claim)
            <a href="{{ route('claims.show', $claim) }}" class="list-row">
                @if ($claim->report->thumb_url)
                    <img src="{{ $claim->report->thumb_url }}" class="thumb" alt="">
                @else
                    <div class="thumb"><div class="photo-empty found"><i class="bi bi-box-seam"></i></div></div>
                @endif
                <div class="flex-grow-1 min-w-0">
                    <div class="fw-bold text-truncate">{{ $claim->report->title }}</div>
                    <div class="small-caption">Diajukan {{ $claim->created_at->diffForHumans() }}</div>
                </div>
                <span class="status-badge s-{{ $claim->status }}">{{ $claim->status === 'approved' ? 'Serah terima berjalan' : $claim->status_label }}</span>
            </a>
        @empty
            <div class="empty-state">
                <i class="bi bi-patch-question"></i>
                Tidak ada barang yang sedang Anda klaim.
                <div class="mt-3"><a href="{{ route('map') }}" class="btn btn-outline-ink btn-sm">Cari barangmu di Peta Global</a></div>
            </div>
        @endforelse
    </div>
@else
    @php($items = $tab === 'lost' ? $lost : $found)
    @foreach (['Aktif' => $items->filter->isOpen(), 'Riwayat' => $items->reject->isOpen()] as $heading => $group)
        @continue($heading === 'Riwayat' && $group->isEmpty())
        <div class="section-card">
            <div class="section-title">{{ $heading }} ({{ $group->count() }})</div>
            @forelse ($group as $report)
                <a href="{{ route('reports.show', $report) }}" class="list-row">
                    @if ($report->thumb_url)
                        <img src="{{ $report->thumb_url }}" class="thumb" alt="">
                    @else
                        <div class="thumb"><div class="photo-empty {{ $report->type }}"><i class="bi bi-{{ $report->category->icon }}"></i></div></div>
                    @endif
                    <div class="flex-grow-1 min-w-0">
                        <span class="status-badge s-{{ $report->status }}">{{ $report->status_label }}</span>
                        <div class="fw-bold mt-1 text-truncate">{{ $report->title }}</div>
                        <div class="small-caption">{{ $report->event_at->diffForHumans() }} · {{ $report->place_name }}</div>
                        @if ($report->isOpen() && $report->expires_at)
                            <div class="small-caption">Aktif sampai {{ $report->expires_at->translatedFormat('d F Y') }}</div>
                        @endif
                    </div>
                    <div class="text-end small">
                        @php($candidates = $report->isLost() ? $report->lost_candidates : $report->found_candidates)
                        @if ($candidates)
                            <span class="type-label found"><i class="bi bi-binoculars"></i> {{ $candidates }} kandidat</span>
                        @endif
                        @if ($report->pending_claims)
                            <div class="mt-1"><span class="status-badge s-pending">{{ $report->pending_claims }} klaim menunggu keputusanmu</span></div>
                        @endif
                        @if ($report->handover_claims || $claims->where('lost_report_id', $report->id)->where('status', 'approved')->isNotEmpty())
                            <div class="mt-1"><span class="status-badge s-approved">Serah terima berjalan</span></div>
                        @endif
                    </div>
                </a>
                @if ($report->canBeExtended())
                    <form method="POST" action="{{ route('reports.extend', $report) }}" class="mb-2">
                        @csrf
                        <button class="btn btn-brand btn-sm">Perpanjang 30 hari</button>
                    </form>
                @endif
            @empty
                <div class="empty-state">
                    <i class="bi bi-inbox"></i>
                    {{ $emptyText[$tab] }}
                    <div class="mt-3"><a href="{{ route('reports.create', ['type' => $tab]) }}" class="btn btn-brand btn-sm">Buat laporan</a></div>
                </div>
            @endforelse
        </div>
    @endforeach
@endif
@endsection
