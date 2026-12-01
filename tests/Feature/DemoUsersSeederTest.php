<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\DemoUsersSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DemoUsersSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_demo_accounts_are_reusable_and_keep_their_password_permanent(): void
    {
        $this->app->make(DemoUsersSeeder::class)->run();
        $this->app->make(DemoUsersSeeder::class)->run();

        $accounts = [
            'evelyn@demo.com' => ['Evelyn Ting', 'super_admin'],
            'nerrilyn@demo.com' => ['Nerrilyn Francia', 'employee'],
            'norelyn@demo.com' => ['Norelyn Malitic', 'employee'],
            'marcelino@demo.com' => ['Marcelino Ting', 'super_admin'],
            'miguel@demo.com' => ['Miguel Eduardo Ting', 'super_admin'],
            'giorella@demo.com' => ['Giorella Flores', 'employee'],
            'richard@demo.com' => ['Richard Atienza', 'employee'],
            'arla@demo.com' => ['Arla Portia Saquido', 'employee'],
        ];

        $this->assertDatabaseCount('users', 8);
        $this->assertDatabaseCount('model_has_roles', 8);

        foreach ($accounts as $email => [$name, $role]) {
            $user = User::where('email', $email)->firstOrFail();

            $this->assertSame($name, $user->name);
            $this->assertTrue(password_verify('password123', $user->password));
            $this->assertFalse($user->must_change_password);
            $this->assertTrue($user->hasRole($role));
        }
    }

    public function test_demo_accounts_cannot_be_seeded_outside_local_or_testing(): void
    {
        app()->detectEnvironment(fn (): string => 'production');

        try {
            $this->expectException(\RuntimeException::class);
            $this->expectExceptionMessage('Demo accounts can only be seeded in local or testing environments.');

            $this->app->make(DemoUsersSeeder::class)->run();
        } finally {
            app()->detectEnvironment(fn (): string => 'testing');
        }
    }
}
