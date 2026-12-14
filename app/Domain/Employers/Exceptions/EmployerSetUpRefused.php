<?php

declare(strict_types=1);

namespace App\Domain\Employers\Exceptions;

use RuntimeException;

/**
 * Only an approved application that has no employer yet can be set up (PHASES.md P1-D5).
 */
final class EmployerSetUpRefused extends RuntimeException {}
