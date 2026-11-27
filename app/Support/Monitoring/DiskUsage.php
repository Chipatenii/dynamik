<?php

declare(strict_types=1);

namespace App\Support\Monitoring;

use RuntimeException;

/**
 * How full the server's disk is, in whole percent. A class of its own, so tests can
 * stand in for a full disk.
 */
class DiskUsage
{
    public function percentUsed(string $path): int
    {
        $total = @disk_total_space($path);
        $free = @disk_free_space($path);

        if ($total === false || $free === false || $total <= 0) {
            throw new RuntimeException('Could not read the disk size.');
        }

        return (int) floor(100 * ($total - $free) / $total);
    }
}
