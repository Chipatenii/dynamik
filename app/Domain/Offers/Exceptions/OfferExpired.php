<?php

declare(strict_types=1);

namespace App\Domain\Offers\Exceptions;

use RuntimeException;

/**
 * The offer's 24 hours have passed (CLAUDE.md section 7, offer expiry).
 */
final class OfferExpired extends RuntimeException {}
