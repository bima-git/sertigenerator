<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Enums\CertificateMode;
use App\Exceptions\TextOverflowException;
use App\Pdf\CertificateRenderer;
use App\Services\SampleCertificateData;
use DateTimeImmutable;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\View\View;

/**
 * Halaman pemeriksa hasil render PDF di browser. Hanya memakai data contoh,
 * tidak mengakses basis data penerbitan.
 */
final class CertificatePreviewController extends Controller
{
    public function index(
        Request $request,
        SampleCertificateData $samples,
    ): View {
        $semua = $samples->samples($this->tanggalTerbit());
        [$jenis, $sampel, $mode, $guides] = $this->pilihan($request, $semua);

        return view('pratinjau', [
            'jenis' => $jenis,
            'jenisTersedia' => array_values(array_unique(array_column($semua, 'jenis'))),
            'sampel' => $sampel,
            'semuaSampel' => array_values(array_filter(
                $semua,
                fn (array $item): bool => $item['jenis'] === $jenis,
            )),
            'mode' => $mode,
            'modeTersedia' => CertificateMode::cases(),
            'guides' => $guides,
            'namaUji' => mb_substr(trim((string) $request->query('nama', '')), 0, 100),
            'pdfUrl' => route('pratinjau.pdf', array_filter([
                'jenis' => $jenis,
                'sampel' => $sampel['berkas'],
                'mode' => $mode->value,
                'nama' => mb_substr(trim((string) $request->query('nama', '')), 0, 100),
            ]) + ['guides' => $guides ? 1 : 0]),
        ]);
    }

    public function pdf(
        Request $request,
        CertificateRenderer $renderer,
        SampleCertificateData $samples,
    ): Response {
        $semua = $samples->samples($this->tanggalTerbit());
        [$jenis, $sampel, $mode, $guides] = $this->pilihan($request, $semua);

        try {
            $isi = $renderer->render(
                $jenis,
                $sampel['data'],
                $mode,
                $this->denganLatar($request, $jenis),
                null,
                $guides,
            );
        } catch (TextOverflowException) {
            // Tampil di dalam bingkai pratinjau: nama uji memang boleh dibuat kepanjangan.
            return response('Nama contoh tidak muat di sertifikat walau huruf sudah diperkecil. Persingkat nama uji.', 422, [
                'Content-Type' => 'text/plain; charset=UTF-8',
            ]);
        }

        return $this->kirim($isi, $sampel['berkas']);
    }

    /**
     * Contoh tata letak untuk form Terbitkan (Design System 7.3 "Lihat Layout Contoh"):
     * data contoh bertanda air PRATINJAU, boleh dibuka semua pengguna yang masuk.
     */
    public function contoh(
        Request $request,
        string $jenis,
        CertificateRenderer $renderer,
        SampleCertificateData $samples,
    ): Response {
        // Bootcamp punya dua format; ?bernomor=0 memilih yang tanpa nomor.
        $sampel = collect($samples->samples($this->tanggalTerbit()))->first(
            fn (array $item): bool => $item['jenis'] === $jenis
                && ($jenis !== 'bootcamp' || isset($item['data']['nomor_lengkap']) === $request->boolean('bernomor', true)),
        );
        abort_unless($sampel, 404);

        $isi = $renderer->render($jenis, $sampel['data'], CertificateMode::Pratinjau, $this->denganLatar($request, $jenis));

        return $this->kirim($isi, $sampel['berkas']);
    }

    private function kirim(string $isi, string $berkas): Response
    {
        return response($isi, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="'.$berkas.'"',
            'Cache-Control' => 'no-store',
        ]);
    }

    private function tanggalTerbit(): DateTimeImmutable
    {
        return new DateTimeImmutable('2026-10-24 10:00:00');
    }

    /**
     * Menentukan jenis, sampel, mode, dan garis bantu dari query string.
     * Nilai asing untuk jenis dianggap 404 supaya tidak menutupi salah ketik.
     *
     * @param  list<array{jenis: string, berkas: string, data: array<string, string>}>  $semua
     * @return array{0: string, 1: array{jenis: string, berkas: string, data: array<string, string>}, 2: CertificateMode, 3: bool}
     */
    private function pilihan(Request $request, array $semua): array
    {
        $jenis = (string) ($request->query('jenis') ?: 'seminar');
        $jenisTersedia = array_values(array_unique(array_column($semua, 'jenis')));

        abort_unless(in_array($jenis, $jenisTersedia, true), 404, "Jenis '{$jenis}' tidak dikenal.");

        $kelompok = array_values(array_filter(
            $semua,
            fn (array $item): bool => $item['jenis'] === $jenis,
        ));

        $berkas = (string) $request->query('sampel', '');
        $sampel = $kelompok[0];

        foreach ($kelompok as $item) {
            if ($item['berkas'] === $berkas) {
                $sampel = $item;
            }
        }

        $mode = CertificateMode::tryFrom((string) $request->query('mode', '')) ?? CertificateMode::Terbit;

        // Nama uji bebas untuk memeriksa nama panjang (Design System 7.3, Uji Layout).
        $namaUji = mb_substr(trim((string) $request->query('nama', '')), 0, 100);
        if ($namaUji !== '') {
            $sampel['data']['nama_peserta'] = $namaUji;
        }

        return [$jenis, $sampel, $mode, $request->boolean('guides')];
    }

    private function denganLatar(Request $request, string $jenis): bool
    {
        if ($request->has('latar')) {
            return $request->boolean('latar');
        }

        return is_file(base_path((string) config("layout.{$jenis}.background")));
    }
}
