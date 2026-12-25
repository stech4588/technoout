<?php

namespace App\Models\Concerns;

use App\Services\CompanyContext;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

trait OwnedByCompany
{
    protected static function bootOwnedByCompany(): void
    {
        static::addGlobalScope('company', function (Builder $query): void {
            $id = app(CompanyContext::class)->id();
            if ($id !== null) {
                $query->where($query->getModel()->qualifyColumn('company_id'), $id);
            }
        });

        static::creating(function (Model $record): void {
            $id = app(CompanyContext::class)->id();
            if ($id !== null) {
                abort_if($record->company_id !== null && (int) $record->company_id !== $id, 403);
                $record->company_id = $id;
            }
        });

        static::updating(function (Model $record): void {
            abort_if($record->isDirty('company_id'), 403, 'Record ownership cannot be changed.');
        });
    }
}
