<?php

declare(strict_types=1);

namespace App\Domain\Employers\Exceptions;

use RuntimeException;

/**
 * SYSTEM_DESIGN.md section 4: at most max_portal_users active portal users per employer.
 */
final class EmployerUserLimitReached extends RuntimeException {}
