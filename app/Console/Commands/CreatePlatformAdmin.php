<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Services\Audit\AuditLogger;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;

class CreatePlatformAdmin extends Command
{
    protected $signature = 'platform:make-admin';

    protected $description = 'Create the first platform administrator';

    public function handle(): int
    {
        if (User::query()->where('role', 'platform_admin')->exists()) {
            $this->components->error('A platform administrator already exists.');

            return self::FAILURE;
        }

        $name = $this->components->ask('Administrator name');
        $email = $this->components->ask('Administrator email');
        $password = $this->components->secret('Password (minimum 12 characters)');
        $confirmation = $this->components->secret('Confirm password');

        validator(
            ['name' => $name, 'email' => $email, 'password' => $password, 'confirmation' => $confirmation],
            [
                'name' => ['required', 'string', 'max:255'],
                'email' => [
                    'required', 'email', 'max:255',
                    Rule::unique('users', 'email')->where('role', 'platform_admin')->whereNull('tenant_id'),
                ],
                'password' => ['required', 'string', 'confirmed:confirmation', 'min:12'],
                'confirmation' => ['required', 'string'],
            ],
        )->validate();

        $admin = new User;
        $admin->forceFill([
            'tenant_id' => null,
            'name' => $name,
            'email' => $email,
            'password' => Hash::make($password),
            'role' => 'platform_admin',
            'is_active' => true,
        ])->save();
        app(AuditLogger::class)->logPlatform(
            'platform_admin.created',
            (int) $admin->id,
            User::class,
            (int) $admin->id,
            $admin->email,
            ['name' => $admin->name, 'is_active' => true],
        );

        $this->components->info('Platform administrator created. Sign in at /platform/login.');

        return self::SUCCESS;
    }
}
