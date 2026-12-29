<?php

declare(strict_types=1);

namespace App\Domain\Applications\Jobs;

use App\Domain\Applications\Actions\RemoveAdvanceDocument;
use App\Domain\Applications\Exceptions\DocumentSubmitted;
use App\Domain\Applications\Models\AdvanceDocument;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Support\Facades\Config;

/**
 * Every hour (SYSTEM_DESIGN.md sections 6.8 and 7): deletes files uploaded for an application
 * that was not submitted within 24 hours. A file sent with an application is never touched.
 */
final class DeleteUnsentDocuments implements ShouldQueue
{
    use Dispatchable;
    use Queueable;

    public function handle(RemoveAdvanceDocument $remove): void
    {
        AdvanceDocument::query()
            ->whereNull('advance_id')
            ->where('created_at', '<=', now()->subHours(Config::integer('advances.unsent_documents_hours')))
            ->eachById(static function (AdvanceDocument $document) use ($remove): void {
                try {
                    $remove->handle($document);
                } catch (DocumentSubmitted) {
                    // The borrower submitted it a moment ago, so it stays.
                }
            }, 100);
    }
}
