@extends('layouts.app')

@section('title', 'Terlalu banyak permintaan')

@section('content')
<div class="section-card empty-state my-5 mx-auto" style="max-width: 520px">
    <i class="bi bi-hourglass-split"></i>
    <h1 class="h4 text-body">Terlalu banyak permintaan</h1>
    <p>Tunggu sebentar lalu coba lagi.</p>
    <a href="{{ url()->previous() }}" class="btn btn-ink btn-sm">Kembali</a>
</div>
@endsection
