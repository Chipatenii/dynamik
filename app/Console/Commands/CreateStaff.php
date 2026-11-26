<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domain\Identity\Actions\CreateStaffMember;
use App\Domain\Identity\Enums\StaffRole;
use Illuminate\Auth\Passwords\PasswordBroker;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\Validator;

/**
 * Creates a staff account from the server's command line, for the first admin before
 * anyone can log in (PHASES.md P1-09). It prints the one-time link to set the password
 * on screen instead of emailing it, and never writes it to a log.
 */
final class CreateStaff extends Command
{
    protected $signature = 'app:create-staff {email} {name} {role=admin : admin, loan_officer, accounts or viewer}';

    protected $description = 'Create a staff account and print a one-time link to set its password';

    public function handle(CreateStaffMember $create): int
    {
        $input = ['email' => $this->argument('email'), 'name' => $this->argument('name'), 'role' => $this->argument('role')];

        $validator = Validator::make($input, [
            'email' => ['required', 'string', 'email', 'max:255', 'unique:users,email'],
            'name' => ['required', 'string', 'max:255'],
            'role' => ['required', 'string', 'in:'.implode(',', array_map(fn (StaffRole $role): string => $role->value, StaffRole::cases()))],
        ]);

        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $error) {
                $this->error($error);
            }

            return self::FAILURE;
        }

        $member = $create->handle((string) $input['name'], (string) $input['email'], StaffRole::from((string) $input['role']), sendInvitation: false);

        $broker = Password::broker('staff');

        if (! $broker instanceof PasswordBroker) {
            $this->error('The staff password broker is not configured.');

            return self::FAILURE;
        }

        $url = route('admin.password.reset', ['token' => $broker->createToken($member), 'email' => $member->email]);

        $this->info('Staff account created. Open this link to set the password. It works once and expires in '.(string) config('auth.passwords.staff.expire').' minutes.');
        $this->line($url);

        return self::SUCCESS;
    }
}
