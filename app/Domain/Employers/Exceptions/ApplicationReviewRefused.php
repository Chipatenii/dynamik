<?php

declare(strict_types=1);

namespace App\Domain\Employers\Exceptions;

use RuntimeException;

/**
 * A review step that the application's status or documents do not allow (P1-D4).
 */
final class ApplicationReviewRefused extends RuntimeException {}
