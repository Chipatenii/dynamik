<?php

declare(strict_types=1);

namespace App\Domain\Reporting\Enums;

/**
 * What a report column holds, so the screen, the PDF and Excel each show it their own way.
 */
enum ColumnFormat: string
{
    case Text = 'text';
    // A code with its words in lang/en/reports.php.
    case Label = 'label';
    case Number = 'number';
    case Date = 'date';
    case Money = 'money';
}
