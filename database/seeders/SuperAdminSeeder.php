<?php

namespace Database\Seeders;

use App\Models\Group;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use RuntimeException;

class SuperAdminSeeder extends Seeder
{
    public function run(): void
    {
        $password = env('ERP_ADMIN_PASSWORD');

        if (!$password || strlen($password) < 12) {
            throw new RuntimeException(
                'Set ERP_ADMIN_PASSWORD in .env (at least 12 characters) before running SuperAdminSeeder.'
            );
        }

        DB::transaction(function () use ($password) {

            $group = Group::firstOrCreate(
                ['name' => 'Super Administrator'],
                [
                    'description' => 'Protected system administration group.',
                    'is_active' => true,
                ]
            );

            User::firstOrCreate(
                ['username' => 'superadmin'],
                [
                    'employee_id' => null,
                    'group_id' => $group->id,
                    'email' => null,
                    'password' => Hash::make($password),
                    'is_active' => true,
                    'must_change_password' => true,
                ]
            );
        });
    }
}
