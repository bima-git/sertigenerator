<?php

namespace Tests\Feature\Admin;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Feature test untuk dukungan email pada CRUD pengguna admin.
 *
 * Rule validasi yang dipakai aplikasi adalah `email` (RFC), bukan `email:rfc,dns`,
 * sehingga test tidak bergantung pada DNS dan tetap aman dijalankan offline.
 */
class UserEmailManagementTest extends TestCase
{
    use RefreshDatabase;

    private function createAdmin(array $attr = []): User
    {
        return User::factory()->create([
            'peran' => 'admin',
            'aktif' => true,
        ] + $attr);
    }

    private function createOperator(array $attr = []): User
    {
        return User::factory()->create([
            'peran' => 'operator',
            'aktif' => true,
        ] + $attr);
    }

    private function payload(array $override = []): array
    {
        return $override + [
            'nama' => 'Budi Santoso',
            'username' => 'budisantoso',
            'peran' => 'operator',
            'aktif' => '1',
        ];
    }

    public function test_create_tanpa_email_menyimpan_null(): void
    {
        $this->actingAs($this->createAdmin());

        $response = $this->post('/admin/pengguna/baru', $this->payload());

        $response->assertRedirect('/admin/pengguna');
        $response->assertSessionHasNoErrors();

        $user = User::where('username', 'budisantoso')->firstOrFail();
        $this->assertNull($user->email);
    }

    public function test_create_dengan_email_valid_menyimpan_email_ternormalisasi(): void
    {
        $this->actingAs($this->createAdmin());

        $response = $this->post('/admin/pengguna/baru', $this->payload([
            'email' => '  Budi.Santoso@Gmail.COM ',
        ]));

        $response->assertRedirect('/admin/pengguna');
        $response->assertSessionHasNoErrors();

        $this->assertSame(
            'budi.santoso@gmail.com',
            User::where('username', 'budisantoso')->firstOrFail()->email
        );
    }

    public function test_create_dengan_email_tidak_valid_ditolak(): void
    {
        $this->actingAs($this->createAdmin());

        $response = $this->post('/admin/pengguna/baru', $this->payload([
            'email' => 'bukan-email',
        ]));

        $response->assertSessionHasErrors('email');
        $this->assertSame(0, User::where('username', 'budisantoso')->count());
    }

    public function test_create_dengan_email_duplikat_ditolak(): void
    {
        $this->actingAs($this->createAdmin());
        $this->createOperator(['email' => 'dipakai@gmail.com']);

        // Kapitalisasi berbeda tetap dianggap duplikat setelah normalisasi.
        $response = $this->post('/admin/pengguna/baru', $this->payload([
            'email' => 'DIPAKAI@gmail.com',
        ]));

        $response->assertSessionHasErrors('email');
        $this->assertSame(0, User::where('username', 'budisantoso')->count());
    }

    public function test_edit_dapat_menyimpan_email_baru(): void
    {
        $this->actingAs($this->createAdmin());
        $operator = $this->createOperator(['username' => 'operatorlama', 'email' => null]);

        $response = $this->post("/admin/pengguna/{$operator->id}/ubah", [
            'nama' => $operator->nama,
            'username' => $operator->username,
            'email' => 'operator.baru@gmail.com',
        ]);

        $response->assertRedirect('/admin/pengguna');
        $response->assertSessionHasNoErrors();
        $this->assertSame('operator.baru@gmail.com', $operator->fresh()->email);
    }

    public function test_edit_tanpa_mengubah_email_milik_sendiri_tidak_konflik_unique(): void
    {
        $this->actingAs($this->createAdmin());
        $operator = $this->createOperator([
            'username' => 'operatorsendiri',
            'email' => 'sendiri@gmail.com',
        ]);

        $response = $this->post("/admin/pengguna/{$operator->id}/ubah", [
            'nama' => 'Nama Diperbarui',
            'username' => $operator->username,
            'email' => 'sendiri@gmail.com',
        ]);

        $response->assertRedirect('/admin/pengguna');
        $response->assertSessionHasNoErrors();
        $this->assertSame('sendiri@gmail.com', $operator->fresh()->email);
        $this->assertSame('Nama Diperbarui', $operator->fresh()->nama);
    }

    public function test_edit_dengan_email_duplikat_milik_pengguna_lain_ditolak(): void
    {
        $this->actingAs($this->createAdmin());
        $this->createOperator(['email' => 'dipakai@gmail.com']);
        $operator = $this->createOperator([
            'username' => 'target',
            'email' => 'target@gmail.com',
        ]);

        $response = $this->post("/admin/pengguna/{$operator->id}/ubah", [
            'nama' => $operator->nama,
            'username' => $operator->username,
            'email' => 'dipakai@gmail.com',
        ]);

        $response->assertSessionHasErrors('email');
        $this->assertSame('target@gmail.com', $operator->fresh()->email);
    }

    public function test_edit_dapat_mengosongkan_email(): void
    {
        $this->actingAs($this->createAdmin());
        $operator = $this->createOperator([
            'username' => 'punyaemail',
            'email' => 'isi@gmail.com',
        ]);

        $response = $this->post("/admin/pengguna/{$operator->id}/ubah", [
            'nama' => $operator->nama,
            'username' => $operator->username,
            'email' => '',
        ]);

        $response->assertRedirect('/admin/pengguna');
        $response->assertSessionHasNoErrors();
        $this->assertNull($operator->fresh()->email);
    }

    public function test_pengguna_legacy_tanpa_email_tetap_dapat_diedit(): void
    {
        $this->actingAs($this->createAdmin());
        $legacy = $this->createOperator([
            'username' => 'akunlama',
            'email' => null,
            'nama' => 'Nama Lama',
        ]);

        $response = $this->post("/admin/pengguna/{$legacy->id}/ubah", [
            'nama' => 'Nama Baru',
            'username' => 'akunlama',
            'peran' => 'operator',
            'aktif' => '1',
        ]);

        $response->assertRedirect('/admin/pengguna');
        $response->assertSessionHasNoErrors();

        $legacy->refresh();
        $this->assertSame('Nama Baru', $legacy->nama);
        $this->assertSame('operator', $legacy->peran);
        $this->assertTrue($legacy->aktif);
        $this->assertNull($legacy->email);
    }
}
