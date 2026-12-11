<?php

namespace App\Console\Commands;

use App\Models\Department;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

class CreateAdmin extends Command
{
    protected $signature = 'app:create-admin';

    protected $description = 'Create the first administrator of a new installation';

    public function handle(): int
    {
        $data = ['name' => $this->ask('Name'), 'email' => $this->ask('Email'), 'password' => $this->secret('Password (10 characters or more)')];
        $check = Validator::make($data, ['name' => 'required|max:255', 'email' => 'required|email|unique:users', 'password' => 'required|min:10']);
        if ($check->fails()) {
            array_map($this->error(...), $check->errors()->all());

            return self::FAILURE;
        }

        DB::transaction(function () use ($data) {
            $user = User::create($data)->assignRole('admin');
            $department = Department::firstOrCreate(['code' => 'ADMIN'], ['name' => 'Administration']);
            $user->employee()->create(['employee_number' => sprintf('E%04d', $user->id), 'department_id' => $department->id, 'job_title' => 'Administrator']);
        });
        $this->info('Administrator created.');

        return self::SUCCESS;
    }
}
