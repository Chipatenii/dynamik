<?php

declare(strict_types=1);

namespace App\Domain\EmployerPayments\Actions;

use App\Domain\Collections\Models\DeductionSchedule;
use App\Domain\EmployerPayments\Exceptions\RemittanceRefused;
use App\Domain\EmployerPayments\Models\EmployerRemittance;
use App\Domain\EmployerPayments\Notifications\RemittanceNotifier;
use App\Domain\EmployerPayments\Support\EmployerBalance;
use App\Domain\EmployerPayments\Support\RemittanceProof;
use App\Domain\Employers\Models\EmployerUser;
use App\Domain\Identity\Enums\UserType;
use App\Domain\Identity\Models\User;
use App\Domain\Kyc\Exceptions\UnreadableDocument;
use App\Domain\Kyc\Support\DocumentSanitizer;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * The employer uploads the proof of their combined payment for a payday (PHASES.md P2-E3).
 * It changes no balance. Until Accounts record the money, a new proof replaces the old one.
 */
final readonly class UploadRemittanceProof
{
    public function __construct(private DocumentSanitizer $sanitizer, private RemittanceNotifier $notifier) {}

    /**
     * @throws AuthorizationException
     * @throws RemittanceRefused
     * @throws UnreadableDocument
     */
    public function handle(DeductionSchedule $schedule, User $employerUser, UploadedFile $file): EmployerRemittance
    {
        if ($employerUser->type !== UserType::Employer || ! $employerUser->is_active
            || ! EmployerUser::query()->where('user_id', $employerUser->id)->where('employer_id', $schedule->employer_id)->exists()) {
            throw new AuthorizationException('Only the employer who paid can upload the proof.');
        }

        // Decoding images is slow, so it happens before the row lock is taken.
        $document = $this->sanitizer->sanitize($file);
        $path = RemittanceProof::newPath($document);

        try {
            [$remittance, $previous] = DB::transaction(function () use ($schedule, $employerUser, $document, $path): array {
                $locked = DeductionSchedule::query()->withoutGlobalScopes()->lockForUpdate()->findOrFail($schedule->id);

                if (! EmployerBalance::owedFor($locked->employer_id, $locked->payday)->isPositive()) {
                    throw new RemittanceRefused('remittance_nothing_owed');
                }

                $remittance = EmployerRemittance::forPayday($locked->employer_id, $locked->payday)->whereNull('recorded_at')->first()
                    ?? new EmployerRemittance(['employer_id' => $locked->employer_id, 'payday' => $locked->payday->toDateString()]);
                $previous = $remittance->exists ? $remittance->proof_path : null;

                RemittanceProof::store($remittance, $document, $path, $employerUser);
                $remittance->save();

                return [$remittance, $previous];
            });
        } catch (Throwable $exception) {
            RemittanceProof::disk()->delete($path);

            throw $exception;
        }

        if ($previous !== null) {
            RemittanceProof::disk()->delete($previous);
        }

        $this->notifier->proofUploaded($schedule);

        return $remittance;
    }
}
