<?php

namespace App\Models\Concerns;

use App\Models\Branch;
use App\Services\CompanyContext;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

trait OwnedByBranch
{
    protected static function bootOwnedByBranch(): void
    {
        static::addGlobalScope('branch', function (Builder $query): void {
            $branch = app(CompanyContext::class)->branchId();
            if ($branch !== null) {
                $query->where($query->getModel()->qualifyColumn('branch_id'), $branch);
            }
        });

        static::creating(function (Model $record): void {
            $context = app(CompanyContext::class);
            if ($context->id() === null) {
                return;
            }

            $branch = $context->branchId();
            $selected = $record->branch_id !== null ? (int) $record->branch_id : null;
            abort_if($branch !== null && $selected !== null && $branch !== $selected, 403);
            if ($selected !== null) {
                abort_unless(Branch::whereKey($selected)->where('company_id', $context->id())->exists(), 403);
            }

            $record->branch_id = $selected ?? $branch ?? Branch::mainId($context->id());
        });

        static::updating(function (Model $record): void {
            abort_if($record->isDirty('branch_id'), 403, 'Branch ownership cannot be changed.');
        });
    }
}
