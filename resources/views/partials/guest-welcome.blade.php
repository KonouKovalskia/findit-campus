@guest
    <div class="guest-welcome mb-2">
        <button type="button" class="btn-close float-end" aria-label="Tutup" data-close-welcome></button>
        <div class="fw-bold mb-2">Kehilangan atau menemukan barang di kampus?</div>
        <div class="d-flex gap-2">
            <a href="{{ route('reports.create', ['type' => 'lost']) }}" class="btn btn-sm btn-outline-ink flex-fill"><i class="bi bi-search me-1"></i>Saya kehilangan</a>
            <a href="{{ route('reports.create', ['type' => 'found']) }}" class="btn btn-sm btn-outline-ink flex-fill"><i class="bi bi-check-circle me-1"></i>Saya menemukan</a>
        </div>
    </div>
@endguest
