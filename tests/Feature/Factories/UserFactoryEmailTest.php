<?php

namespace Tests\Feature\Factories;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class UserFactoryEmailTest extends TestCase
{
    use RefreshDatabase;

    public function test_factory_menghasilkan_email_valid(): void
    {
        $user = User::factory()->create();

        $this->assertNotNull($user->email);
        $this->assertNotFalse(filter_var($user->email, FILTER_VALIDATE_EMAIL));
    }

    public function test_factory_menghasilkan_email_unik(): void
    {
        $emails = User::factory()->count(10)->create()->pluck('email');

        $this->assertCount(10, $emails);
        $this->assertCount(10, $emails->unique());
    }

    public function test_factory_dapat_digunakan_pada_sqlite_in_memory(): void
    {
        $this->assertSame('sqlite', DB::connection()->getDriverName());

        $user = User::factory()->create();

        $this->assertDatabaseHas('users', [
            'id' => $user->id,
            'email' => $user->email,
        ]);
    }

    public function test_factory_mendukung_override_email_null_untuk_akun_legacy(): void
    {
        $user = User::factory()->create(['email' => null]);

        $this->assertNull($user->email);
        $this->assertDatabaseHas('users', [
            'id' => $user->id,
            'email' => null,
        ]);
    }
}
