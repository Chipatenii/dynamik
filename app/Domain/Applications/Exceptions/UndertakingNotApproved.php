<?php

declare(strict_types=1);

namespace App\Domain\Applications\Exceptions;

use RuntimeException;

/**
 * The client has not approved the employer undertaking yet, so no advance can be approved.
 */
final class UndertakingNotApproved extends RuntimeException {}
