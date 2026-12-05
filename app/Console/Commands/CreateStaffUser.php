<?php

namespace App\Console\Commands;

use App\Domain\Security\PermissionMatrix;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;

class CreateStaffUser extends Command
{
    protected $signature = 'sacco:user:create {name} {email} {role}';

    protected $description = 'Create a staff account after an active administrator re-authenticates';

    public function handle(): int
    {
        $administratorEmail = $this->components->ask('Administrator email');
        $administratorPassword = $this->components->secret('Administrator password');
        $administrator = User::where('email', $administratorEmail)
            ->where('role', 'system_admin')
            ->where('is_active', true)
            ->first();

        if (! $administrator || ! Hash::check($administratorPassword, $administrator->password)) {
            $this->components->error('Administrator credentials could not be verified.');

            return self::FAILURE;
        }

        $roles = array_values(array_diff(array_keys(PermissionMatrix::MATRIX), ['system_admin', 'member']));
        $name = (string) $this->argument('name');
        $email = (string) $this->argument('email');
        $role = (string) $this->argument('role');
        $password = $this->components->secret('New staff password (minimum 12 characters)');
        $confirmation = $this->components->secret('Confirm new staff password');

        validator(
            [
                'name' => $name,
                'email' => $email,
                'role' => $role,
                'password' => $password,
                'password_confirmation' => $confirmation,
            ],
            [
                'name' => ['required', 'string', 'max:255'],
                'email' => [
                    'required', 'email', 'max:255',
                    Rule::unique('users', 'email')
                        ->where('tenant_id', $administrator->tenant_id)
                        ->where('role', $role),
                ],
                'role' => ['required', 'in:'.implode(',', $roles)],
                'password' => ['required', 'string', 'confirmed', 'min:12'],
                'password_confirmation' => ['required', 'string'],
            ],
        )->validate();

        DB::transaction(function () use ($name, $email, $role, $password, $administrator): void {
            $user = new User;
            $user->forceFill([
                'tenant_id' => $administrator->tenant_id,
                'name' => $name,
                'email' => $email,
                'password' => $password,
                'role' => $role,
                'is_active' => true,
            ])->save();

            app(AuditLogger::class)->log(
                'user.created',
                (int) $administrator->id,
                User::class,
                (int) $user->id,
                $user->email,
                tenantId: (int) $administrator->tenant_id,
                after: ['name' => $user->name, 'role' => $user->role, 'is_active' => true],
            );
        });

        $this->components->info('Staff account created. The password was not logged.');

        return self::SUCCESS;
    }
}
