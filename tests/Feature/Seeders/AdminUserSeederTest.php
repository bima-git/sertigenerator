<?php

namespace Tests\Feature\Seeders;

use App\Models\User;
use Database\Seeders\AdminUserSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use RuntimeException;
use Tests\TestCase;

class AdminUserSeederTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @var array<string, array{env_ada: bool, env: mixed, server_ada: bool, server: mixed}>
     */
    private array $envSebelumnya = [];

    protected function tearDown(): void
    {
        foreach ($this->envSebelumnya as $kunci => $nilai) {
            if ($nilai['env_ada']) {
                $_ENV[$kunci] = $nilai['env'];
            } else {
                unset($_ENV[$kunci]);
            }

            if ($nilai['server_ada']) {
                $_SERVER[$kunci] = $nilai['server'];
            } else {
                unset($_SERVER[$kunci]);
            }
        }

        $this->envSebelumnya = [];

        parent::tearDown();
    }

    private function aturEnv(array $nilai): void
    {
        foreach ($nilai as $kunci => $isi) {
            if (! array_key_exists($kunci, $this->envSebelumnya)) {
                $this->envSebelumnya[$kunci] = [
                    'env_ada' => array_key_exists($kunci, $_ENV),
                    'env' => $_ENV[$kunci] ?? null,
                    'server_ada' => array_key_exists($kunci, $_SERVER),
                    'server' => $_SERVER[$kunci] ?? null,
                ];
            }

            $_ENV[$kunci] = $isi;
            $_SERVER[$kunci] = $isi;
        }
    }

    private function jalankanSeeder(): void
    {
        (new AdminUserSeeder)->setContainer($this->app)->run();
    }

    public function test_admin_baru_dibuat_dengan_email_valid(): void
    {
        $this->aturEnv([
            'ADMIN_USERNAME' => 'adminbaru',
            'ADMIN_NAMA' => 'Admin Baru',
            'ADMIN_PASSWORD' => 'rahasia123',
            'ADMIN_EMAIL' => 'AdminBaru@Example.TEST',
        ]);

        $this->jalankanSeeder();

        $admin = User::query()->where('username', 'adminbaru')->first();

        $this->assertNotNull($admin);
        $this->assertSame('adminbaru@example.test', $admin->email);
        $this->assertSame('Admin Baru', $admin->nama);
        $this->assertSame('admin', $admin->peran);
        $this->assertTrue($admin->aktif);
        $this->assertTrue(Hash::check('rahasia123', $admin->password));
    }

    public function test_admin_password_tetap_wajib(): void
    {
        $this->aturEnv([
            'ADMIN_USERNAME' => 'adminbaru',
            'ADMIN_NAMA' => 'Admin Baru',
            'ADMIN_PASSWORD' => '',
            'ADMIN_EMAIL' => 'adminbaru@example.test',
        ]);

        try {
            $this->jalankanSeeder();
            $this->fail('AdminUserSeeder seharusnya menolak ADMIN_PASSWORD kosong.');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('ADMIN_PASSWORD', $e->getMessage());
        }

        $this->assertSame(0, User::count());
    }

    public function test_admin_email_kosong_untuk_admin_baru_menghasilkan_error_jelas(): void
    {
        $this->aturEnv([
            'ADMIN_USERNAME' => 'adminbaru',
            'ADMIN_NAMA' => 'Admin Baru',
            'ADMIN_PASSWORD' => 'rahasia123',
            'ADMIN_EMAIL' => '',
        ]);

        try {
            $this->jalankanSeeder();
            $this->fail('AdminUserSeeder seharusnya menolak ADMIN_EMAIL kosong untuk admin baru.');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('ADMIN_EMAIL', $e->getMessage());
        }

        $this->assertSame(0, User::count());
    }

    public function test_admin_email_tidak_valid_ditolak(): void
    {
        $this->aturEnv([
            'ADMIN_USERNAME' => 'adminbaru',
            'ADMIN_NAMA' => 'Admin Baru',
            'ADMIN_PASSWORD' => 'rahasia123',
            'ADMIN_EMAIL' => 'bukan-email',
        ]);

        try {
            $this->jalankanSeeder();
            $this->fail('AdminUserSeeder seharusnya menolak ADMIN_EMAIL yang tidak valid.');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('ADMIN_EMAIL', $e->getMessage());
        }

        $this->assertSame(0, User::count());
    }

    public function test_admin_existing_dengan_email_null_diisi_tanpa_mengubah_kredensial_dan_status(): void
    {
        $admin = User::factory()->create([
            'username' => 'admin',
            'email' => null,
            'nama' => 'Nama Lama',
            'password' => Hash::make('sandi-lama'),
            'peran' => 'admin',
            'aktif' => false,
        ]);

        $this->aturEnv([
            'ADMIN_USERNAME' => 'admin',
            'ADMIN_NAMA' => 'Nama Baru',
            'ADMIN_PASSWORD' => 'sandi-baru',
            'ADMIN_EMAIL' => 'admin@example.test',
        ]);

        $this->jalankanSeeder();

        $admin->refresh();

        $this->assertSame('admin@example.test', $admin->email);
        $this->assertSame('Nama Lama', $admin->nama);
        $this->assertSame('admin', $admin->peran);
        $this->assertFalse($admin->aktif);
        $this->assertTrue(Hash::check('sandi-lama', $admin->password));
        $this->assertFalse(Hash::check('sandi-baru', $admin->password));
        $this->assertSame(1, User::count());
    }

    public function test_admin_existing_dengan_email_berbeda_tidak_ditimpa(): void
    {
        $admin = User::factory()->create([
            'username' => 'admin',
            'email' => 'lama@example.test',
            'peran' => 'admin',
        ]);

        $this->aturEnv([
            'ADMIN_USERNAME' => 'admin',
            'ADMIN_NAMA' => 'Administrator',
            'ADMIN_PASSWORD' => 'rahasia123',
            'ADMIN_EMAIL' => 'baru@example.test',
        ]);

        $this->jalankanSeeder();

        $this->assertSame('lama@example.test', $admin->fresh()->email);
        $this->assertSame(1, User::count());
    }

    public function test_admin_existing_dengan_email_sama_tetap_idempotent(): void
    {
        $admin = User::factory()->create([
            'username' => 'admin',
            'email' => 'admin@example.test',
            'password' => Hash::make('sandi-lama'),
            'peran' => 'admin',
        ]);

        $this->aturEnv([
            'ADMIN_USERNAME' => 'admin',
            'ADMIN_NAMA' => 'Administrator',
            'ADMIN_PASSWORD' => 'sandi-baru',
            'ADMIN_EMAIL' => 'admin@example.test',
        ]);

        $this->jalankanSeeder();
        $this->jalankanSeeder();

        $admin->refresh();

        $this->assertSame(1, User::count());
        $this->assertSame('admin@example.test', $admin->email);
        $this->assertTrue(Hash::check('sandi-lama', $admin->password));
    }

    public function test_konflik_email_dengan_akun_lain_ditolak_tanpa_mengubah_data(): void
    {
        $lain = User::factory()->create([
            'email' => 'dipakai@example.test',
        ]);

        $admin = User::factory()->create([
            'username' => 'admin',
            'email' => null,
            'peran' => 'admin',
        ]);

        $this->aturEnv([
            'ADMIN_USERNAME' => 'admin',
            'ADMIN_NAMA' => 'Administrator',
            'ADMIN_PASSWORD' => 'rahasia123',
            'ADMIN_EMAIL' => 'dipakai@example.test',
        ]);

        try {
            $this->jalankanSeeder();
            $this->fail('AdminUserSeeder seharusnya menolak email yang sudah dipakai akun lain.');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('sudah digunakan', $e->getMessage());
        }

        $this->assertNull($admin->fresh()->email);
        $this->assertSame('dipakai@example.test', $lain->fresh()->email);
        $this->assertSame(2, User::count());
    }

    public function test_konflik_email_pada_admin_baru_tidak_membuat_akun(): void
    {
        User::factory()->create([
            'email' => 'dipakai@example.test',
        ]);

        $this->aturEnv([
            'ADMIN_USERNAME' => 'adminbaru',
            'ADMIN_NAMA' => 'Admin Baru',
            'ADMIN_PASSWORD' => 'rahasia123',
            'ADMIN_EMAIL' => 'dipakai@example.test',
        ]);

        try {
            $this->jalankanSeeder();
            $this->fail('AdminUserSeeder seharusnya menolak email yang sudah dipakai akun lain.');
        } catch (RuntimeException $e) {
            $this->assertStringContainsString('sudah digunakan', $e->getMessage());
        }

        $this->assertSame(0, User::where('username', 'adminbaru')->count());
        $this->assertSame(1, User::count());
    }
}
