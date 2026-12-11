<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;

/** Safe to run on every start. */
class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call([RoleSeeder::class, ReferenceSeeder::class]);

        if (filled(config('app.demo_password')) && ! User::exists()) {
            $this->call(DemoSeeder::class);
        }
    }
}
