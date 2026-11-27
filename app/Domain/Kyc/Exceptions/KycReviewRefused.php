<?php

declare(strict_types=1);

namespace App\Domain\Kyc\Exceptions;

use RuntimeException;

/**
 * A review step the borrower's KYC is not ready for, such as approving while a file is
 * still waiting for review.
 */
final class KycReviewRefused extends RuntimeException {}
