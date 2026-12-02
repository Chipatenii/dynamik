<?php

declare(strict_types=1);

namespace App\Domain\Identity\Exceptions;

use RuntimeException;

/**
 * An account move SYSTEM_DESIGN.md section 6.1 does not allow from the current status.
 */
final class AccountTransitionRefused extends RuntimeException {}
