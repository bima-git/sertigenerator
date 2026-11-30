<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use RuntimeException;

class AdminUserSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $username = trim((string) env('ADMIN_USERNAME', 'admin'));
        $nama = trim((string) env('ADMIN_NAMA', 'Administrator'));
        $password = (string) env('ADMIN_PASSWORD', '');
        $email = strtolower(trim((string) env('ADMIN_EMAIL', '')));

        if ($password === '') {
            throw new RuntimeException(
                'ADMIN_PASSWORD belum diatur. Tambahkan ADMIN_PASSWORD ke .env sebelum menjalankan AdminUserSeeder.'
            );
        }

        if ($username === '') {
            throw new RuntimeException(
                'ADMIN_USERNAME kosong. Isi ADMIN_USERNAME pada .env dengan username admin.'
            );
        }

        if (mb_strlen($username) > 50) {
            throw new RuntimeException(
                'ADMIN_USERNAME melebihi 50 karakter. Perpendek nilai ADMIN_USERNAME pada .env.'
            );
        }

        if ($nama === '') {
            throw new RuntimeException(
                'ADMIN_NAMA kosong. Isi ADMIN_NAMA pada .env dengan nama admin.'
            );
        }

        if (mb_strlen($nama) > 100) {
            throw new RuntimeException(
                'ADMIN_NAMA melebihi 100 karakter. Perpendek nilai ADMIN_NAMA pada .env.'
            );
        }

        if ($email !== '') {
            if (mb_strlen($email) > 255) {
                throw new RuntimeException(
                    'ADMIN_EMAIL melebihi 255 karakter. Perpendek nilai ADMIN_EMAIL pada .env.'
                );
            }

            if (! filter_var($email, FILTER_VALIDATE_EMAIL)) {
                throw new RuntimeException(
                    'ADMIN_EMAIL bukan alamat email yang valid. Periksa nilai ADMIN_EMAIL pada .env.'
                );
            }
        }

        $admin = User::query()->where('username', $username)->first();

        if ($admin !== null) {
            if ($admin->peran !== 'admin') {
                $this->command?->warn(
                    "Akun dengan username \"{$username}\" sudah ada (peran: {$admin->peran}). Tidak ada perubahan."
                );

                return;
            }

            $this->sinkronkanEmail($admin, $email);

            return;
        }

        if ($email === '') {
            throw new RuntimeException(
                'ADMIN_EMAIL belum diatur. Tambahkan ADMIN_EMAIL ke .env sebelum membuat akun admin baru.'
            );
        }

        $this->pastikanEmailTersedia($email);

        User::query()->create([
            'username' => $username,
            'email' => $email,
            'nama' => $nama,
            'password' => Hash::make($password),
            'peran' => 'admin',
            'aktif' => true,
            'gagal_login' => 0,
            'terkunci_sampai' => null,
        ]);

        $this->command?->info("Akun admin \"{$username}\" berhasil dibuat.");
    }

    /**
     * Isi email admin lama hanya bila masih kosong.
     *
     * Password, username, nama, peran, dan status tidak pernah diubah di sini.
     */
    private function sinkronkanEmail(User $admin, string $email): void
    {
        if ($admin->email !== null) {
            if ($email === '') {
                $this->command?->info(
                    "Akun admin \"{$admin->username}\" sudah ada dengan email terisi. Tidak ada perubahan."
                );

                return;
            }

            if (strcasecmp($admin->email, $email) === 0) {
                $this->command?->info(
                    "Akun admin \"{$admin->username}\" sudah ada dengan email yang sama. Tidak ada perubahan."
                );

                return;
            }

            $this->command?->warn(
                "Akun admin \"{$admin->username}\" sudah ada dengan email berbeda. Email tidak ditimpa."
            );

            return;
        }

        if ($email === '') {
            $this->command?->warn(
                "Akun admin \"{$admin->username}\" sudah ada, tetapi email belum diisi. Atur ADMIN_EMAIL untuk melengkapinya."
            );

            return;
        }

        $this->pastikanEmailTersedia($email, $admin->id);

        $admin->update(['email' => $email]);

        $this->command?->info("Email akun admin \"{$admin->username}\" diisi: {$email}.");
    }

    /**
     * Pastikan email belum dipakai akun lain (perbandingan case-insensitive).
     */
    private function pastikanEmailTersedia(string $email, ?int $kecualiId = null): void
    {
        $query = User::query()->whereRaw('LOWER(email) = ?', [$email]);

        if ($kecualiId !== null) {
            $query->where('id', '!=', $kecualiId);
        }

        if ($query->exists()) {
            throw new RuntimeException(
                "ADMIN_EMAIL \"{$email}\" sudah digunakan oleh akun lain. Gunakan email lain atau kosongkan ADMIN_EMAIL."
            );
        }
    }
}
