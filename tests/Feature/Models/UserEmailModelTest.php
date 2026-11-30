<?php

namespace Tests\Feature\Models;

use App\Models\User;
use Illuminate\Contracts\Auth\CanResetPassword;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class UserEmailModelTest extends TestCase
{
    use RefreshDatabase;

    public function test_email_dapat_disimpan_melalui_mass_assignment(): void
    {
        $user = User::create([
            'username' => 'budi',
            'email' => 'budi@example.test',
            'nama' => 'Budi',
            'password' => 'rahasia123',
            'peran' => 'operator',
            'aktif' => true,
        ]);

        $this->assertSame('budi@example.test', $user->email);
        $this->assertDatabaseHas('users', [
            'id' => $user->id,
            'email' => 'budi@example.test',
        ]);
    }

    public function test_email_null_tetap_kompatibel_untuk_akun_lama(): void
    {
        $user = User::factory()->create(['email' => null]);

        $this->assertNull($user->email);

        $user->refresh();

        $this->assertNull($user->email);
        $this->assertDatabaseHas('users', [
            'id' => $user->id,
            'email' => null,
        ]);
    }

    public function test_login_username_tetap_berjalan_untuk_user_dengan_email(): void
    {
        $user = User::factory()->create([
            'username' => 'operator-email',
            'email' => 'operator@example.test',
            'password' => Hash::make('rahasia123'),
        ]);

        $response = $this->postJson(route('api.login'), [
            'username' => 'operator-email',
            'password' => 'rahasia123',
        ]);

        $response->assertOk()
            ->assertJson([
                'success' => true,
                'user' => [
                    'username' => 'operator-email',
                ],
            ]);

        $this->assertAuthenticatedAs($user);
    }

    public function test_fondasi_password_reset_memakai_atribut_email(): void
    {
        $user = User::factory()->create([
            'email' => 'reset@example.test',
        ]);

        $this->assertInstanceOf(CanResetPassword::class, $user);
        $this->assertSame('reset@example.test', $user->getEmailForPasswordReset());

        $akunLama = User::factory()->create(['email' => null]);

        $this->assertNull($akunLama->getEmailForPasswordReset());
    }
}
