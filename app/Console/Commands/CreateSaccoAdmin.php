<?php

namespace App\Console\Commands;

use App\Models\Tenant;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;

class CreateSaccoAdmin extends Command
{
    protected $signature = 'sacco:make-admin {tenant_code=ASIFIWE}';

    protected $description = 'Create the first technical administrator using interactive prompts';

    public function handle(): int
    {
        $tenant = Tenant::query()->where('code', strtoupper((string) $this->argument('tenant_code')))->first();
        if (! $tenant) {
            $this->components->error('The requested SACCO tenant does not exist.');

            return self::FAILURE;
        }

        if (User::where('tenant_id', $tenant->id)->where('role', 'system_admin')->exists()) {
            $this->components->error('A system administrator already exists.');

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
                    Rule::unique('users', 'email')
                        ->where('tenant_id', $tenant->id)
                        ->where('role', 'system_admin'),
                ],
                'password' => ['required', 'string', 'confirmed:confirmation', 'min:12'],
                'confirmation' => ['required', 'string'],
            ],
        )->validate();

        $user = new User;
        $user->forceFill([
            'tenant_id' => $tenant->id,
            'name' => $name,
            'email' => $email,
            'password' => Hash::make($password),
            'role' => 'system_admin',
            'is_active' => true,
        ])->save();

        app(AuditLogger::class)->log(
            'user.created',
            null,
            User::class,
            (int) $user->id,
            $user->email,
            reason: 'Initial tenant administrator created via CLI.',
            after: ['name' => $user->name, 'role' => $user->role, 'is_active' => true],
            tenantId: (int) $tenant->id,
        );

        $this->components->info('Administrator created. This role cannot post financial transactions.');

        return self::SUCCESS;
    }
}
