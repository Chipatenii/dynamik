<?php

declare(strict_types=1);

namespace App\Domain\Employers\Exceptions;

use RuntimeException;

/**
 * The application is with Dynamik for review, or decided, so the applicant cannot change it.
 */
final class ApplicationLocked extends RuntimeException {}
