@extends('layouts.app')

@section('title', 'Klaim #' . $claim->id)

@section('content')
@php
    $steps = [
        ['label' => 'Diajukan', 'state' => 'done'],
        ['label' => 'Dicek penemu', 'state' => match ($claim->status) {
            'pending' => 'current', 'rejected' => 'fail', 'cancelled' => $claim->reviewed_at ? 'done' : '', default => 'done',
        }],
        ['label' => 'Diserahkan', 'state' => match ($claim->status) {
            'returned' => 'done', 'approved' => 'current', default => '',
        }],
    ];
@endphp

<div class="row justify-content-center">
    <div class="col-lg-9">
        <nav class="mb-3 small">
            @if ($isFinder || $isClaimant)
                <a href="{{ route('reports.mine', ['tab' => $isFinder ? 'found' : 'claims']) }}" class="text-muted"><i class="bi bi-arrow-left me-1"></i>{{ $isFinder ? 'Barang temuan saya' : 'Klaim saya' }}</a>
            @else
                <a href="{{ route('admin.claims.show', $claim) }}" class="text-muted"><i class="bi bi-arrow-left me-1"></i>Kelola klaim ini di halaman admin</a>
            @endif
        </nav>

        <div class="section-card">
            <div class="d-flex gap-3 align-items-center mb-3">
                @if ($claim->report->thumb_url)
                    <img src="{{ $claim->report->thumb_url }}" class="thumb thumb-lg" alt="">
                @endif
                <div class="flex-grow-1 min-w-0">
                    <span class="status-badge s-{{ $claim->status }}">{{ $claim->status_label }}</span>
                    <h1 class="h4 mt-1 mb-0"><a href="{{ route('reports.show', $claim->report) }}">{{ $claim->report->title }}</a></h1>
                    <div class="small-caption">Ditemukan oleh {{ $claim->report->user->short_name }} · {{ $claim->report->place_name }}</div>
                </div>
            </div>

            <div class="timeline" aria-label="Status klaim">
                @foreach ($steps as $step)
                    <div class="step {{ $step['state'] }}">
                        <span class="node">
                            @if ($step['state'] === 'done')<i class="bi bi-check-lg"></i>
                            @elseif ($step['state'] === 'fail')<i class="bi bi-x-lg"></i>
                            @else {{ $loop->iteration }} @endif
                        </span>
                        {{ $step['label'] }}
                    </div>
                @endforeach
            </div>

            @if ($claim->status === 'pending')
                <div class="secret-note"><i class="bi bi-hourglass-split"></i><span>{{ $isFinder ? 'Cocokkan jawaban di bawah dengan ciri rahasia yang kamu catat, lalu putuskan.' : 'Klaim terkirim. Menunggu penemu mencocokkan jawabanmu. Kamu akan mendapat notifikasi saat klaim diputuskan.' }}</span></div>
            @elseif ($claim->status === 'rejected')
                <div class="flash flash-error"><i class="bi bi-x-circle-fill"></i><div><strong>Klaim ditolak.</strong> {{ $claim->admin_note }}</div></div>
            @elseif ($claim->status === 'approved')
                <div class="flash flash-success"><i class="bi bi-check-circle-fill"></i><div><strong>Klaim disetujui penemu.</strong> Atur waktu dan tempat serah terima lewat chat di bawah.@if ($claim->admin_note) Catatan: {{ $claim->admin_note }}@endif</div></div>
            @elseif ($claim->status === 'returned')
                <div class="flash flash-success"><i class="bi bi-bag-check-fill"></i><div><strong>Barang sudah diserahkan</strong> {{ $claim->returned_at?->diffForHumans() }}. Terima kasih sudah memakai FindIt Campus.</div></div>
            @elseif ($claim->status === 'cancelled')
                <div class="flash flash-error"><i class="bi bi-slash-circle"></i><div>Klaim dibatalkan.@if ($claim->admin_note) {{ $claim->admin_note }}@endif</div></div>
            @endif

            <div class="row g-3 mt-1">
                @if ($isFinder || Auth::user()->isAdmin())
                    <div class="col-12">
                        <div class="small-caption fw-bold"><i class="bi bi-shield-lock me-1"></i>Ciri rahasia yang {{ $isFinder ? 'kamu' : 'penemu' }} tulis</div>
                        <p class="mb-0">{{ $claim->report->secret_detail }}</p>
                    </div>
                @endif
                <div class="col-md-6">
                    <div class="small-caption fw-bold">Jawaban ciri khusus</div>
                    <p class="mb-0">{{ $claim->secret_answer }}</p>
                </div>
                <div class="col-md-6">
                    <div class="small-caption fw-bold">Bukti kepemilikan</div>
                    <p class="mb-0">{{ $claim->proof }}</p>
                    @if ($claim->proof_photo_url)
                        <a href="{{ $claim->proof_photo_url }}" target="_blank" rel="noopener"><img src="{{ $claim->proof_photo_url }}" alt="Foto bukti kepemilikan" class="mt-2 rounded" style="max-width: 220px"></a>
                    @endif
                </div>
            </div>

            @if ($isFinder && $claim->status === 'pending')
                <div class="row g-3 mt-1">
                    <div class="col-md-6">
                        <form method="POST" action="{{ route('claims.approve', $claim) }}" data-confirm="Setujui klaim ini? Klaim lain yang menunggu untuk barang ini akan otomatis ditolak.">
                            @csrf
                            <label for="approve-note" class="form-label">Catatan (opsional)</label>
                            <input type="text" name="note" id="approve-note" class="form-control mb-2" maxlength="255" placeholder="Contoh: jawaban sesuai">
                            <button class="btn btn-found w-100"><i class="bi bi-check-lg me-1"></i>Setujui, buka chat</button>
                        </form>
                    </div>
                    <div class="col-md-6">
                        <form method="POST" action="{{ route('claims.reject', $claim) }}">
                            @csrf
                            <label for="reject-note" class="form-label required">Alasan penolakan</label>
                            <input type="text" name="note" id="reject-note" class="form-control mb-2 @error('note') is-invalid @enderror" maxlength="255" value="{{ old('note') }}" placeholder="Contoh: ciri yang disebut tidak sesuai">
                            @error('note')
                                <div class="invalid-feedback mb-2">{{ $message }}</div>
                            @enderror
                            <button class="btn btn-outline-danger w-100"><i class="bi bi-x-lg me-1"></i>Tolak</button>
                        </form>
                    </div>
                </div>
            @endif

            @if ($claim->status === 'approved' && ($isFinder || $isClaimant))
                @php($myConfirm = $isFinder ? $claim->finder_confirmed_at : $claim->claimant_confirmed_at)
                <div class="section-title mt-4"><i class="bi bi-bag-check"></i>Serah terima</div>
                <p class="small-caption mb-2">Barang dianggap kembali setelah penemu dan pengklaim sama-sama mengonfirmasi.</p>
                <ul class="list-unstyled small mb-3">
                    <li><i class="bi bi-{{ $claim->finder_confirmed_at ? 'check-circle-fill text-success' : 'circle' }} me-1"></i>Penemu {{ $claim->finder_confirmed_at ? 'sudah menyerahkan' : 'belum mengonfirmasi' }}</li>
                    <li><i class="bi bi-{{ $claim->claimant_confirmed_at ? 'check-circle-fill text-success' : 'circle' }} me-1"></i>Pengklaim {{ $claim->claimant_confirmed_at ? 'sudah menerima' : 'belum mengonfirmasi' }}</li>
                </ul>
                @if (! $myConfirm)
                    <form method="POST" action="{{ route('claims.returned', $claim) }}" data-confirm="{{ $isFinder ? 'Barang sudah kamu serahkan ke pengklaim?' : 'Barang sudah kamu terima dari penemu?' }}">
                        @csrf
                        <button class="btn btn-found"><i class="bi bi-bag-check me-1"></i>{{ $isFinder ? 'Saya sudah menyerahkan barang' : 'Saya sudah menerima barang' }}</button>
                    </form>
                @endif
            @endif

            <div class="d-flex flex-wrap gap-2 mt-3">
                @if ($isClaimant && $claim->isActive() && ! $claim->finder_confirmed_at)
                    <form method="POST" action="{{ route('claims.cancel', $claim) }}" data-confirm="Batalkan klaim ini?">
                        @csrf
                        <button class="btn btn-outline-danger btn-sm">Batalkan klaim</button>
                    </form>
                @endif
            </div>

            @if ($isFinder && $claim->status === 'approved' && ! $claim->claimant_confirmed_at)
                <details class="mt-3">
                    <summary class="small-caption">Serah terima gagal atau salah orang?</summary>
                    <form method="POST" action="{{ route('claims.revoke', $claim) }}" class="mt-2" data-confirm="Batalkan persetujuan? Barang akan bisa diklaim lagi oleh orang lain.">
                        @csrf
                        <label for="revoke-note" class="form-label required">Alasan</label>
                        <input type="text" name="revoke_note" id="revoke-note" class="form-control mb-2 @error('revoke_note') is-invalid @enderror" maxlength="255" value="{{ old('revoke_note') }}" placeholder="Contoh: pengklaim tidak bisa menyebut isi dompet saat bertemu">
                        @error('revoke_note')
                            <div class="invalid-feedback mb-2">{{ $message }}</div>
                        @enderror
                        <button class="btn btn-outline-danger btn-sm">Batalkan persetujuan</button>
                    </form>
                </details>
            @endif
        </div>

        {{-- Chat serah terima (AJAX) --}}
        @if ($claim->chatOpen())
            <div class="section-card">
                <div class="section-title"><i class="bi bi-chat-dots"></i>Chat serah terima</div>
                <div class="chat-box" id="chat-box" aria-live="polite">
                    <div class="text-center small-caption" id="chat-empty">Belum ada pesan. Sapa dulu dan sepakati tempat bertemu.</div>
                </div>
                @if ($claim->status === 'approved' && ($isFinder || $isClaimant))
                    <form class="chat-form" id="chat-form" autocomplete="off">
                        <input type="text" class="form-control" id="chat-input" maxlength="1000" placeholder="Tulis pesan…" aria-label="Tulis pesan">
                        <button class="btn btn-ink" aria-label="Kirim"><i class="bi bi-send"></i></button>
                    </form>
                @elseif ($claim->status === 'approved')
                    <div class="chat-form justify-content-center small-caption">Chat ini hanya untuk penemu dan pengklaim.</div>
                @else
                    <div class="chat-form justify-content-center small-caption">Chat ditutup karena serah terima sudah selesai.</div>
                @endif
                <div class="small-caption mt-2"><i class="bi bi-shield-check me-1"></i>Bertemulah di tempat ramai di dalam kampus, misalnya lobby gedung atau pos satpam.</div>
            </div>
        @endif
    </div>
</div>
@endsection

@section('scripts')
    @if ($claim->chatOpen())
        <script>
            window.FINDIT_CHAT = { url: "{{ route('ajax.messages.index', $claim) }}", open: {{ $claim->status === 'approved' ? 'true' : 'false' }} };
        </script>
        <script src="{{ asset('js/chat.js') }}"></script>
    @endif
@endsection
