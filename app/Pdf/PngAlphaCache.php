<?php

declare(strict_types=1);

namespace App\Pdf;

use App\Exceptions\RenderException;

/**
 * TCPDF memisahkan kanal transparan PNG piksel demi piksel pada setiap render (1-3 detik per gambar).
 * Render terjadi di dalam kunci database (PRD aturan 5), sehingga penerbitan serentak bisa menunggu
 * sampai gagal. Di sini hasil pemisahan dibuat sekali lalu dipakai ulang, dengan rumus yang sama
 * persis dengan TCPDF::ImagePngAlpha (jalur GD), jadi isi PDF tidak berubah.
 */
final class PngAlphaCache
{
    /**
     * @return array{0: string, 1: string}|null [gambar tanpa alfa, mask alfa]; null bila PNG tidak transparan.
     */
    public static function split(string $path): ?array
    {
        $header = (string) file_get_contents($path, false, null, 0, 26);

        // Byte ke-25 adalah tipe warna PNG; 4 dan 6 memiliki kanal alfa.
        if (! str_starts_with($header, "\x89PNG") || ! in_array(ord($header[25] ?? "\0"), [4, 6], true)) {
            return null;
        }

        $dir = storage_path('framework/cache/pdf-images');
        $key = md5($path.'|'.filemtime($path).'|'.filesize($path));
        $plain = "{$dir}/{$key}-plain.png";
        $mask = "{$dir}/{$key}-mask.png";

        if (! is_file($plain) || ! is_file($mask)) {
            if (! is_dir($dir) && ! @mkdir($dir, 0775, true) && ! is_dir($dir)) {
                throw new RenderException("Folder '{$dir}' tidak bisa dibuat.");
            }

            self::buat($path, $plain, $mask);
        }

        return [$plain, $mask];
    }

    private static function buat(string $path, string $plain, string $mask): void
    {
        $img = imagecreatefrompng($path);

        if ($img === false) {
            throw new RenderException("Gambar '{$path}' tidak bisa dibaca.");
        }

        $w = imagesx($img);
        $h = imagesy($img);

        $alfa = imagecreate($w, $h);
        for ($c = 0; $c < 256; $c++) {
            imagecolorallocate($alfa, $c, $c, $c);
        }

        $tabel = [];
        for ($x = 0; $x < $w; $x++) {
            for ($y = 0; $y < $h; $y++) {
                $warna = imagecolorat($img, $x, $y);

                if (! isset($tabel[$warna])) {
                    // Alfa GD 7 bit (0-127), lalu koreksi gamma 2,2 seperti TCPDF.
                    $nilai = (int) (((127 - imagecolorsforindex($img, $warna)['alpha']) / 127) * 255);
                    $tabel[$warna] = (int) (pow($nilai / 255, 2.2) * 255);
                }

                imagesetpixel($alfa, $x, $y, $tabel[$warna]);
            }
        }

        $polos = imagecreatetruecolor($w, $h);
        imagecopy($polos, $img, 0, 0, 0, 0, $w, $h);

        self::simpan($alfa, $mask);
        self::simpan($polos, $plain);
    }

    /** Tulis ke berkas sementara lalu ganti nama, supaya proses lain tidak membaca berkas setengah jadi. */
    private static function simpan(\GdImage $img, string $tujuan): void
    {
        $sementara = $tujuan.'.'.bin2hex(random_bytes(6));

        if (! imagepng($img, $sementara)) {
            throw new RenderException("Berkas '{$tujuan}' tidak bisa ditulis.");
        }

        if (! @rename($sementara, $tujuan)) {
            @unlink($sementara);

            if (! is_file($tujuan)) {
                throw new RenderException("Berkas '{$tujuan}' tidak bisa ditulis.");
            }
        }
    }
}
