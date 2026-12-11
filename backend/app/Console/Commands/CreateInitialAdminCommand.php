<?php

namespace App\Console\Commands;

use App\Models\Role;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;

class CreateInitialAdminCommand extends Command
{
    protected $signature = 'erp:admin:create';

    protected $description = 'Create the first ERP super administrator from a trusted console session';

    public function handle(): int
    {
        if (User::query()->exists()) {
            $this->error('Administrator awal hanya dapat dibuat ketika belum ada pengguna.');

            return self::FAILURE;
        }

        $name = trim((string) $this->ask('Nama administrator'));
        $email = mb_strtolower(trim((string) $this->ask('Email administrator')));
        $password = (string) $this->secret('Kata sandi (minimal 12 karakter)');
        $confirmation = (string) $this->secret('Ulangi kata sandi');

        $validator = Validator::make([
            'name' => $name,
            'email' => $email,
            'password' => $password,
            'password_confirmation' => $confirmation,
        ], [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email:rfc', 'max:255', 'unique:users,email'],
            'password' => ['required', 'confirmed', Password::min(12)->mixedCase()->numbers()],
        ]);

        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $error) {
                $this->error($error);
            }

            return self::FAILURE;
        }

        DB::transaction(function () use ($name, $email, $password): void {
            $user = User::create([
                'name' => $name,
                'email' => $email,
                'password' => $password,
                'is_active' => true,
            ]);

            $role = Role::firstOrCreate(
                ['code' => 'SUPER_ADMIN'],
                [
                    'name' => 'Super Administrator',
                    'description' => 'Administrator penuh untuk pengelolaan ERP.',
                    'is_system' => true,
                    'is_super_admin' => true,
                ]
            );

            $user->roles()->attach($role->id, ['assigned_at' => now()]);
        });

        $this->info('Administrator awal berhasil dibuat. Simpan kredensial melalui pengelola rahasia organisasi.');

        return self::SUCCESS;
    }
}
