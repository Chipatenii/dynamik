<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Domain\Identity\Models\User;
use App\Domain\Identity\Support\EmailCodes;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * PHASES.md P1-R5: borrowers who signed up before email was asked for add and confirm an
 * address before they carry on.
 */
final class EnsureBorrowerEmailConfirmed
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user('borrower');

        if (EmailCodes::enabled() && $user instanceof User && $user->emailForCodes() === null) {
            return redirect()->route('borrower.email.edit');
        }

        return $next($request);
    }
}
