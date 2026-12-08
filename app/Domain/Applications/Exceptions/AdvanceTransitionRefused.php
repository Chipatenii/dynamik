<?php

declare(strict_types=1);

namespace App\Domain\Applications\Exceptions;

use RuntimeException;

/**
 * A move the advance state machine does not allow (SYSTEM_DESIGN.md section 6.4).
 */
final class AdvanceTransitionRefused extends RuntimeException {}
