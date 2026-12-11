<?php

declare(strict_types=1);

namespace App\Domain\Notifications\Exceptions;

use RuntimeException;

/**
 * The SMS provider could not be reached or refused a request. The message holds only what
 * went wrong in general and the HTTP status, never the number, the text or the provider's
 * reply, which may repeat them (CLAUDE.md section 6, rule 13).
 */
final class SmsProviderError extends RuntimeException {}
