@extends('layouts.app')

@section('title', 'Status sudah berubah')

@section('content')
<div class="section-card empty-state my-5 mx-auto" style="max-width: 520px">
    <i class="bi bi-arrow-repeat"></i>
    <h1 class="h4 text-body">Status sudah berubah</h1>
    <p>{{ $exception->getMessage() ?: 'Data ini baru saja diubah orang lain. Muat ulang halaman lalu periksa lagi.' }}</p>
    <a href="{{ url()->previous() }}" class="btn btn-ink btn-sm">Kembali</a>
</div>
@endsection
