<?php

declare(strict_types=1);

namespace App\Domain\Employers\Scopes;

use App\Domain\Employers\Support\CurrentEmployer;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Scope;

/**
 * CLAUDE.md section 6, rule 3: while an employer user is logged in, every query on an
 * employer-facing model returns only their own employer's rows.
 */
final class EmployerScope implements Scope
{
    /**
     * @param  Builder<Model>  $builder
     */
    public function apply(Builder $builder, Model $model): void
    {
        $employerId = CurrentEmployer::id();

        if ($employerId !== null) {
            $builder->where($model->qualifyColumn('employer_id'), $employerId);
        }
    }
}
