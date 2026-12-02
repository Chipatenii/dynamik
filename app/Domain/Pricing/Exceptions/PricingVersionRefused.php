<?php

declare(strict_types=1);

namespace App\Domain\Pricing\Exceptions;

use RuntimeException;

/**
 * A pricing version that would rewrite the past or clash with one already scheduled.
 */
final class PricingVersionRefused extends RuntimeException {}
