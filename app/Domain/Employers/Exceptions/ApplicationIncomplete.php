<?php

declare(strict_types=1);

namespace App\Domain\Employers\Exceptions;

use RuntimeException;

/**
 * Submit was tried before every compulsory answer and document was in.
 */
final class ApplicationIncomplete extends RuntimeException {}
