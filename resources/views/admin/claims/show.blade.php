@extends('layouts.admin')

@section('title', 'Tinjau Klaim #' . $claim->id)

@section('admin_content')
<nav class="mb-3 small"><a href="{{ route('admin.claims.index') }}" class="text-muted"><i class="bi bi-arrow-left me-1"></i>Daftar klaim</a></nav>

<div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-3">
    <div>
        <h1 class="page-title">Klaim #{{ $claim->id }}</h1>
        <span class="status-badge s-{{ $claim->status }}">{{ $claim->status_label }}</span>
        <span class="small-caption ms-2">Diajukan {{ $claim->created_at->translatedFormat('d F Y, H:i') }}</span>
    </div>
    <a href="{{ route('claims.show', $claim) }}" class="btn btn-outline-ink btn-sm"><i class="bi bi-chat-dots me-1"></i>Halaman klaim & chat</a>
</div>

<div class="row g-4">
    <div class="col-xl-8">
        <div class="section-card">
            <div class="section-title"><i class="bi bi-arrow-left-right"></i>Bandingkan ciri</div>
            <div class="compare">
                <div class="side secret">
                    <h6><i class="bi bi-shield-lock me-1"></i>Ciri rahasia dari penemu</h6>
                    <p class="mb-0 fw-semibold">{{ $claim->report->secret_detail ?: '-' }}</p>
                </div>
                <div class="side">
                    <h6><i class="bi bi-person me-1"></i>Jawaban pengklaim</h6>
                    <p class="mb-0 fw-semibold">{{ $claim->secret_answer }}</p>
                </div>
            </div>
            <div class="mt-3">
                <div class="small-caption fw-bold">Bukti kepemilikan</div>
                <p class="mb-0">{{ $claim->proof }}</p>
                @if ($claim->proof_photo_url)
                    <a href="{{ $claim->proof_photo_url }}" target="_blank" rel="noopener"><img src="{{ $claim->proof_photo_url }}" alt="Foto bukti kepemilikan" class="mt-2 rounded" style="max-width: 220px"></a>
                @endif
            </div>
            @if ($claim->lostReport)
                <div class="mt-3">
                    <div class="small-caption fw-bold">Laporan hilang yang ditautkan</div>
                    <a href="{{ route('reports.show', $claim->lostReport) }}" class="link-underline">{{ $claim->lostReport->title }}</a>
                    <span class="small-caption">· {{ $claim->lostReport->event_at->translatedFormat('d M Y H:i') }} · {{ $claim->lostReport->place_name }}</span>
                </div>
            @endif
        </div>

        @if (in_array($claim->status, ['pending', 'approved']))
            <div class="section-card">
                <div class="section-title"><i class="bi bi-shield-exclamation"></i>Sengketa</div>
                <p class="small-caption">Penemu yang memutuskan klaim. Batalkan hanya bila ada laporan penyalahgunaan.</p>
                <form method="POST" action="{{ route('admin.claims.cancel', $claim) }}" data-confirm="Batalkan klaim ini? Pengklaim akan diberi tahu.">
                    @csrf
                    <label for="cancel-note" class="form-label required">Alasan pembatalan</label>
                    <input type="text" name="note" id="cancel-note" class="form-control mb-2 @error('note') is-invalid @enderror" maxlength="255" value="{{ old('note') }}">
                    @error('note')
                        <div class="invalid-feedback mb-2">{{ $message }}</div>
                    @enderror
                    <button class="btn btn-outline-danger btn-sm"><i class="bi bi-slash-circle me-1"></i>Batalkan klaim</button>
                </form>
            </div>
        @endif
        @if ($claim->status !== 'pending')
            <div class="section-card">
                <div class="section-title"><i class="bi bi-clipboard-check"></i>Keputusan</div>
                <p class="mb-1">{{ $claim->status_label }} oleh {{ $claim->reviewer?->name ?? 'sistem' }} {{ $claim->reviewed_at?->diffForHumans() }}.</p>
                @if ($claim->admin_note)<p class="mb-0 text-muted">Catatan: {{ $claim->admin_note }}</p>@endif
                @if ($claim->status === 'approved')
                    <form method="POST" action="{{ route('claims.returned', $claim) }}" class="mt-3" data-confirm="Konfirmasi barang sudah diserahkan?">
                        @csrf
                        <button class="btn btn-found btn-sm"><i class="bi bi-bag-check me-1"></i>Konfirmasi Diserahkan</button>
                    </form>
                @endif
            </div>
        @endif
    </div>

    <div class="col-xl-4">
        <div class="section-card">
            <div class="section-title"><i class="bi bi-box-seam"></i>Barang temuan</div>
            @if ($claim->report->photo_url)
                <img src="{{ $claim->report->photo_url }}" class="w-100 rounded-3 mb-2" style="aspect-ratio:4/3;object-fit:cover" alt="">
            @endif
            <a href="{{ route('reports.show', $claim->report) }}" class="fw-bold">{{ $claim->report->title }}</a>
            <div class="small-caption">{{ $claim->report->category->name }} · {{ $claim->report->place_name }}</div>
            <div class="small-caption">Penemu: {{ $claim->report->user->name }}</div>
        </div>
        <div class="section-card">
            <div class="section-title"><i class="bi bi-person-badge"></i>Pengklaim</div>
            <div class="d-flex gap-2 align-items-center mb-2">
                <span class="avatar">{{ $claim->user->initials }}</span>
                <div><div class="fw-bold">{{ $claim->user->name }}</div><div class="small-caption">{{ $claim->user->nim }} · {{ $claim->user->email }}</div></div>
            </div>
            <div class="small-caption fw-bold mt-2">Riwayat klaim lain</div>
            @forelse ($history as $status => $total)
                <span class="status-badge s-{{ $status }} me-1">{{ \App\Models\Claim::STATUSES[$status] ?? $status }}: {{ $total }}</span>
            @empty
                <span class="small-caption">Belum pernah mengklaim sebelumnya.</span>
            @endforelse
        </div>
    </div>
</div>
@endsection
