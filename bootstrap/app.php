<?php

use App\Exceptions\DuplicateNumberException;
use App\Exceptions\TextOverflowException;
use App\Http\Middleware\EnsureUserIsActive;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Context;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\HttpException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->alias(['active' => EnsureUserIsActive::class]);
        $middleware->redirectUsersTo('/terbitkan');
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // Nomor ganda adalah kesalahan isian, bukan galat server: tampilkan pesannya ke operator.
        $exceptions->render(fn (DuplicateNumberException $e, $request) => $request->expectsJson()
            ? response()->json(['message' => $e->getMessage()], 409)
            : back()->withInput()->with('error', $e->getMessage()));

        // Nama/judul tidak muat di sertifikat (PRD PD-05, PD-06): galat isian 422, bukan 500.
        $exceptions->render(function (TextOverflowException $e, $request) {
            $field = $e->fieldIn($request);
            $pesan = $field === 'nama_peserta'
                ? 'Nama terlalu panjang untuk sertifikat walau huruf sudah diperkecil. Persingkat nama, misalnya dengan menyingkat nama tengah.'
                : 'Teks ini terlalu panjang untuk sertifikat walau huruf sudah diperkecil. Persingkat lalu coba lagi.';

            throw ValidationException::withMessages([$field => [$pesan]]);
        });

        // Galat sistem diberi kode rujukan: tercatat di log dan ditampilkan di halaman 500 (PRD AD-03).
        $exceptions->report(function (Throwable $e) {
            Context::addIf('ref', strtoupper(Str::random(8)));
        });

        // Permintaan JSON (form Terbitkan) juga menerima kode rujukan agar bisa disebut ke admin.
        $exceptions->respond(function (Response $response) {
            $ref = Context::get('ref');
            if ($ref && $response instanceof JsonResponse && $response->getStatusCode() >= 500) {
                $response->setData($response->getData(true) + ['ref' => $ref]);
            }

            return $response;
        });

        // Token form kedaluwarsa (tab lama, sesi habis, atau akun berganti di tab lain).
        // Keluar tetap dijalankan; form lain kembali ke halamannya dengan pesan, bukan halaman 419.
        // Laravel sudah mengubah TokenMismatchException menjadi HttpException 419 sebelum callback ini.
        $exceptions->render(function (HttpException $e, $request) {
            if ($e->getStatusCode() !== 419 || $request->expectsJson()) {
                return null; // Biarkan 419 JSON; issue-form.js sudah menampilkan pesannya.
            }
            if ($request->is('keluar')) {
                auth()->guard('web')->logout();
                $request->session()->invalidate();
                $request->session()->regenerateToken();

                return redirect()->route('login')->with('status', 'Kamu sudah keluar.');
            }

            return back()->withInput($request->except(['password', 'password_lama', 'password_confirmation', '_token']))
                ->with($request->is('masuk') ? 'status' : 'error', 'Halaman sudah terlalu lama terbuka, jadi data belum terkirim. Silakan kirim lagi.');
        });
    })->create();
