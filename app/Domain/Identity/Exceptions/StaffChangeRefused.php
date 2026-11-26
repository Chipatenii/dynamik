<?php

declare(strict_types=1);

namespace App\Domain\Identity\Exceptions;

use RuntimeException;

/**
 * A staff change that would lock people out, such as an admin disabling themselves.
 */
final class StaffChangeRefused extends RuntimeException {}
