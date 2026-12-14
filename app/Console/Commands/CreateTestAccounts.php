<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domain\Employers\Actions\CreateEmployer;
use App\Domain\Employers\Data\EmployerDetails;
use App\Domain\Employers\Enums\ApplicantRole;
use App\Domain\Employers\Enums\EmployerStatus;
use App\Domain\Employers\Enums\RepaymentMethod;
use App\Domain\Employers\Models\Employer;
use App\Domain\Employers\Models\EmployerUser;
use App\Domain\Identity\Actions\CreateStaffMember;
use App\Domain\Identity\Enums\AccountStatus;
use App\Domain\Identity\Enums\StaffRole;
use App\Domain\Identity\Enums\UserType;
use App\Domain\Identity\Models\Borrower;
use App\Domain\Identity\Models\User;
use App\Domain\Identity\Rules\StrongPassword;
use App\Domain\Identity\Support\NrcHasher;
use App\Domain\Identity\Support\ZambianMobile;
use App\Domain\Kyc\Actions\UploadKycDocument;
use App\Domain\Kyc\Enums\DocumentReviewStatus;
use App\Domain\Kyc\Enums\KycDocumentType;
use App\Domain\Kyc\Enums\KycStatus;
use App\Domain\Kyc\Support\DocumentRequirements;
use App\Support\LusakaTime;
use Illuminate\Console\Command;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;
use RuntimeException;

/**
 * Test accounts for every role, so the client can review Phase 1 on staging without
 * registering (PHASES.md section 1, "ready for client review"). Never in production.
 *
 * Every name, email address, NRC and default mobile number is fake (CLAUDE.md section 3,
 * rule 8). One password, typed twice, is used for every account and is never shown,
 * logged or stored except as each account's password hash. Staff and employer users set
 * up 2FA at their first login, like everyone else. Running it again resets the passwords
 * and keeps everything else as the testers left it.
 *
 * The accounts are created directly, as a seeder would, so no emails or SMS go out. Their
 * statuses are set to where the account flow (SYSTEM_DESIGN.md section 6.1) would have
 * left them, and the KYC files go through the normal upload action.
 */
final class CreateTestAccounts extends Command
{
    protected $signature = 'app:create-test-accounts
        {--borrower-phone=* : Mobile numbers for the four test borrowers, in this order: waiting for the employer, waiting for Dynamik, active, rejected. Borrowers get a login code by SMS on each new device, so on staging use phones the testers hold}';

    protected $description = 'Staging and local only: create or refresh fake test accounts for every role';

    private const EMPLOYER_MOU = 'TEST-MOU-0001';

    /**
     * Fake numbers, for local development where login codes show on screen.
     *
     * @var list<string>
     */
    private const DEFAULT_PHONES = ['+260970000101', '+260970000102', '+260970000103', '+260970000104'];

    /**
     * @var list<array{string, string, StaffRole, bool}>
     */
    private const STAFF = [
        ['Test Admin', 'test.admin@example.com', StaffRole::Admin, false],
        ['Test Loan Officer', 'test.officer@example.com', StaffRole::LoanOfficer, false],
        ['Test Accounts', 'test.accounts@example.com', StaffRole::Accounts, false],
        ['Test Viewer', 'test.viewer@example.com', StaffRole::Viewer, false],
        // The CEO or COO approves employer applications (SYSTEM_DESIGN.md section 6.6).
        ['Test CEO', 'test.ceo@example.com', StaffRole::Viewer, true],
    ];

    /**
     * @var list<array{string, string, ApplicantRole}>
     */
    private const EMPLOYER_USERS = [
        ['Test HR Contact', 'test.hr@example.com', ApplicantRole::Hr],
        ['Test Payroll Contact', 'test.payroll@example.com', ApplicantRole::Payroll],
    ];

    /**
     * @var list<array{string, string, string, AccountStatus}>
     */
    private const BORROWERS = [
        ['Test Borrower Waiting Employer', '000101/00/1', 'TEST-101', AccountStatus::PendingEmployer],
        ['Test Borrower Waiting Dynamik', '000102/00/1', 'TEST-102', AccountStatus::PendingLender],
        ['Test Borrower Active', '000103/00/1', 'TEST-103', AccountStatus::Active],
        ['Test Borrower Rejected', '000104/00/1', 'TEST-104', AccountStatus::Rejected],
    ];

    /**
     * @var list<array{string, string, string, string}>
     */
    private array $rows = [];

    public function handle(CreateStaffMember $createStaff, CreateEmployer $createEmployer, UploadKycDocument $upload, NrcHasher $nrcHasher): int
    {
        if (App::environment('production')) {
            $this->error('Test accounts are never created in production.');

            return self::FAILURE;
        }

        $phones = $this->borrowerPhones();

        if ($phones === null) {
            return self::FAILURE;
        }

        $passwordHash = $this->passwordHash();

        if ($passwordHash === null) {
            return self::FAILURE;
        }

        $officer = null;

        foreach (self::STAFF as [$name, $email, $role, $approves]) {
            $member = $this->staffMember($createStaff, $name, $email, $role, $approves, $passwordHash);
            $officer = $role === StaffRole::LoanOfficer ? $member : $officer;
        }

        $employer = Employer::query()->where('mou_reference', self::EMPLOYER_MOU)->first()
            ?? $createEmployer->handle(new EmployerDetails(
                name: 'Test Employer Limited',
                mouReference: self::EMPLOYER_MOU,
                mouStartDate: LusakaTime::today(),
                mouEndDate: null,
                paydayDay: 25,
                repaymentMethod: RepaymentMethod::PayrollDeduction,
                maxTenureMonths: 6,
                payrollCutoffDays: 7,
                status: EmployerStatus::Active,
                maxPortalUsers: 2,
            ));

        $hr = null;

        foreach (self::EMPLOYER_USERS as [$name, $email, $role]) {
            $portalUser = $this->employerUser($employer, $name, $email, $role, $passwordHash);
            $hr = $role === ApplicantRole::Hr ? $portalUser : $hr;
        }

        foreach (self::BORROWERS as $index => [$name, $nrc, $employeeNumber, $status]) {
            $this->borrower($upload, $nrcHasher, $employer, $phones[$index], $name, $nrc, $employeeNumber, $status, $passwordHash, $hr, $officer);
        }

        $this->table(['Portal', 'Name', 'Log in with', 'Role or status'], $this->rows);
        $this->info('Every account uses the password you typed. Staff and employer users set up 2FA at their first login.');
        $this->warn('Borrowers get a login code by SMS on each new device. On staging, run this with --borrower-phone set to phones the testers hold.');

        return self::SUCCESS;
    }

    /**
     * @return list<string>|null
     */
    private function borrowerPhones(): ?array
    {
        $given = array_values(array_filter((array) $this->option('borrower-phone'), is_string(...)));

        if (count($given) > count(self::BORROWERS)) {
            $this->error('Give at most '.count(self::BORROWERS).' borrower mobile numbers.');

            return null;
        }

        $phones = [];

        foreach (self::DEFAULT_PHONES as $index => $default) {
            if (! isset($given[$index])) {
                $phones[] = $default;

                continue;
            }

            $normalised = ZambianMobile::normalise($given[$index]);

            if ($normalised === null) {
                $this->error('Each borrower mobile number must be a Zambian mobile number, such as 0970000000.');

                return null;
            }

            $phones[] = $normalised;
        }

        if (count(array_unique($phones)) !== count($phones)) {
            $this->error('Give each test borrower a different mobile number.');

            return null;
        }

        return $phones;
    }

    private function passwordHash(): ?string
    {
        $password = (string) $this->secret('Password for every test account');
        $again = (string) $this->secret('Type it again');

        if ($password !== $again) {
            $this->error('The two passwords are different.');

            return null;
        }

        // The rules every borrower password meets (SECURITY.md item 11).
        $validator = Validator::make(['password' => $password], [
            'password' => ['required', 'string', 'min:'.Config::integer('identity.password_min_length'), 'max:255', new StrongPassword],
        ]);

        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $error) {
                $this->error($error);
            }

            return null;
        }

        return Hash::make($password);
    }

    private function staffMember(CreateStaffMember $createStaff, string $name, string $email, StaffRole $role, bool $approves, string $passwordHash): ?User
    {
        $user = User::query()->where('email', $email)->first();

        if ($user !== null && $user->type !== UserType::Staff) {
            $this->error("{$email} belongs to an account that is not staff. It was left alone.");

            return null;
        }

        $user ??= $createStaff->handle($name, $email, $role, sendInvitation: false, canApproveEmployers: $approves);
        $user->password = $passwordHash;
        $user->email_verified_at ??= now();
        $user->save();

        $this->rows[] = ['Staff', $name, $email, $approves ? $role->value.', approves employers' : $role->value];

        return $user;
    }

    private function employerUser(Employer $employer, string $name, string $email, ApplicantRole $role, string $passwordHash): ?User
    {
        $user = User::query()->where('email', $email)->first();

        if ($user !== null && $user->type !== UserType::Employer) {
            $this->error("{$email} belongs to an account that is not an employer user. It was left alone.");

            return null;
        }

        if ($user === null) {
            $user = DB::transaction(function () use ($employer, $name, $email, $role, $passwordHash): User {
                $user = new User;
                $user->type = UserType::Employer;
                $user->name = $name;
                $user->email = $email;
                $user->password = $passwordHash;
                $user->email_verified_at = now();
                $user->is_active = true;
                $user->save();

                EmployerUser::query()->create(['employer_id' => $employer->id, 'user_id' => $user->id, 'role' => $role]);

                return $user;
            });
        } else {
            $user->password = $passwordHash;
            $user->save();
        }

        $this->rows[] = ['Employer', $name, $email, $role === ApplicantRole::Hr ? 'HR contact' : 'payroll contact'];

        return $user;
    }

    private function borrower(
        UploadKycDocument $upload,
        NrcHasher $nrcHasher,
        Employer $employer,
        string $phone,
        string $name,
        string $nrc,
        string $employeeNumber,
        AccountStatus $status,
        string $passwordHash,
        ?User $hr,
        ?User $officer,
    ): void {
        $user = User::query()->where('phone', $phone)->first();

        if ($user !== null) {
            if ($user->type !== UserType::Borrower) {
                $this->error("{$name}: the mobile number belongs to an account that is not a borrower. It was left alone.");

                return;
            }

            $user->password = $passwordHash;
            $user->save();
            $this->rows[] = ['Borrower', (string) $user->name, ZambianMobile::format($phone), 'kept as it was'];

            return;
        }

        $nrcHash = $nrcHasher->hash($nrc);

        if (Borrower::query()->where('nrc_hash', $nrcHash)->exists()) {
            $this->error("{$name}: another borrower already has the test NRC {$nrc}. It was left alone.");

            return;
        }

        DB::transaction(function () use ($upload, $employer, $phone, $name, $nrc, $nrcHash, $employeeNumber, $status, $passwordHash, $hr, $officer): void {
            $user = new User;
            $user->type = UserType::Borrower;
            $user->name = $name;
            $user->phone = $phone;
            $user->phone_verified_at = now();
            $user->password = $passwordHash;
            $user->save();

            $borrower = $user->borrower()->create([
                'nrc' => $nrc,
                'nrc_hash' => $nrcHash,
                'employer_id' => $employer->id,
                'employee_number' => $employeeNumber,
            ]);

            // The employer rejects a stranger before any documents are uploaded.
            if ($status !== AccountStatus::Rejected) {
                $this->uploadKyc($upload, $borrower, $employeeNumber);
            }

            $borrower->refresh();

            if (in_array($status, [AccountStatus::PendingLender, AccountStatus::Active], true)) {
                $borrower->employer_confirmed_by = $hr?->id;
                $borrower->employer_confirmed_at = now()->toImmutable();
            }

            if ($status === AccountStatus::Active) {
                $borrower->kycDocuments()->update([
                    'review_status' => DocumentReviewStatus::Accepted->value,
                    'reviewed_by' => $officer?->id,
                    'reviewed_at' => now(),
                ]);
                $borrower->kyc_status = KycStatus::Approved;
                $borrower->lender_confirmed_by = $officer?->id;
                $borrower->lender_confirmed_at = now()->toImmutable();
            }

            if ($status === AccountStatus::Rejected) {
                $borrower->account_status_reason = 'Test account. The employer said this person is not their employee.';
            }

            $borrower->account_status = $status;
            $borrower->save();
        });

        $this->rows[] = ['Borrower', $name, ZambianMobile::format($phone), $status->value];
    }

    /**
     * Uploads the fewest files that complete KYC, through the normal upload action, so they
     * are checked and stored on the private disk like a borrower's own.
     */
    private function uploadKyc(UploadKycDocument $upload, Borrower $borrower, string $marker): void
    {
        foreach (KycDocumentType::cases() as $type) {
            for ($copy = 1; $copy <= DocumentRequirements::min($type); $copy++) {
                // A temporary file with a random name, deleted when it is closed.
                $handle = tmpfile();

                if ($handle === false) {
                    throw new RuntimeException('A temporary file could not be made.');
                }

                try {
                    // A small fake PDF, different for each file, as the same file is never kept twice.
                    fwrite($handle, "%PDF-1.4\n% {$marker} {$type->value} {$copy}\n1 0 obj<<>>endobj\ntrailer<<>>\n%%EOF\n");
                    $path = stream_get_meta_data($handle)['uri'] ?? null;

                    if (! is_string($path)) {
                        throw new RuntimeException('The temporary file has no path.');
                    }

                    // Test mode, as the file was made here and not uploaded through a form.
                    $upload->handle($borrower, $type, new UploadedFile($path, 'test-document.pdf', null, UPLOAD_ERR_OK, true));
                } finally {
                    fclose($handle);
                }
            }
        }
    }
}
