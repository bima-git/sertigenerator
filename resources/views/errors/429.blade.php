@extends('errors.layout')
@section('code', '429')
@section('title', 'Terlalu banyak permintaan')
@section('message')
    @php($detik = (int) (isset($exception) ? ($exception->getHeaders()['Retry-After'] ?? 0) : 0))
    {{ $detik > 0 ? "Coba lagi dalam {$detik} detik." : 'Tunggu sebentar sebelum mencoba lagi.' }}
@endsection
@section('action')
    <button type="button" onclick="history.back()" class="btn btn-secondary"><i class="ph ph-arrow-left"></i>Kembali</button>
@endsection
