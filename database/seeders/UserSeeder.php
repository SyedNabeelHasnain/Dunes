<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\File;

class UserSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $envPassword = (string) config('services.admin.recovery_password', '');
        if (strlen($envPassword) >= 12) {
            $defaultPassword = $envPassword;
        } elseif (app()->environment(['local', 'testing'])) {
            $defaultPassword = $envPassword !== '' ? $envPassword : 'admin123';
        } else {
            // Never seed a weak default password in production when ADMIN_PASSWORD is not securely configured
            $defaultPassword = \Illuminate\Support\Str::password(24);
        }

        $path = database_path('seeders/data/users.json');
        if (File::exists($path)) {
            $users = json_decode(File::get($path), true);
            if (is_array($users)) {
                foreach ($users as $u) {
                    if (User::whereKey($u['id'])->orWhere('email', $u['email'])->exists()) {
                        continue;
                    }

                    (new User)->forceFill([
                        'id' => $u['id'],
                        'name' => ucfirst($u['username']),
                        'email' => $u['email'],
                        'password' => $defaultPassword,
                        'email_verified_at' => now(),
                        'role' => 'super_admin',
                        'is_active' => true,
                    ])->save();
                }
            }
        }

        // Guarantee all standard administrative aliases exist and have verified status
        $adminAccounts = [
            ['email' => 'admin@dunesdiscoverytourism.com', 'name' => 'Admin'],
            ['email' => 'admin@dunesdiscovery.com', 'name' => 'Admin'],
            ['email' => 'dunesdiscovery85@gmail.com', 'name' => 'Admin'],
        ];

        foreach ($adminAccounts as $acc) {
            $existing = User::where('email', $acc['email'])->first();
            if (! $existing) {
                $created = new User();
                $created->forceFill([
                    'name' => $acc['name'],
                    'email' => $acc['email'],
                    'password' => $defaultPassword,
                    'email_verified_at' => now(),
                    'role' => 'super_admin',
                    'is_active' => true,
                ])->save();
            }
        }
    }
}
