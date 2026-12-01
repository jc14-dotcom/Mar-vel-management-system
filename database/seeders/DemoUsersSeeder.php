<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use RuntimeException;

class DemoUsersSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        if (! app()->environment(['local', 'testing'])) {
            throw new RuntimeException('Demo accounts can only be seeded in local or testing environments.');
        }

        $this->call(DatabaseSeeder::class);

        $accounts = [
            ['Evelyn Ting', 'evelyn@demo.com', 'super_admin'],
            ['Nerrilyn Francia', 'nerrilyn@demo.com', 'employee'],
            ['Norelyn Malitic', 'norelyn@demo.com', 'employee'],
            ['Marcelino Ting', 'marcelino@demo.com', 'super_admin'],
            ['Miguel Eduardo Ting', 'miguel@demo.com', 'super_admin'],
            ['Giorella Flores', 'giorella@demo.com', 'employee'],
            ['Richard Atienza', 'richard@demo.com', 'employee'],
            ['Arla Portia Saquido', 'arla@demo.com', 'employee'],
        ];

        foreach ($accounts as [$name, $email, $role]) {
            $user = User::updateOrCreate(
                ['email' => $email],
                [
                    'name' => $name,
                    'password' => 'password123',
                    'email_verified_at' => now(),
                    'is_active' => true,
                    'must_change_password' => false,
                ],
            );

            $user->syncRoles($role);
        }
    }
}
