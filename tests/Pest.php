<?php

declare(strict_types=1);

use Tests\TestCase;

require_once __DIR__.'/Helpers.php';
require_once __DIR__.'/StaffHelpers.php';
require_once __DIR__.'/AdvanceHelpers.php';
require_once __DIR__.'/BackupHelpers.php';

pest()->extend(TestCase::class)->in('Feature');
