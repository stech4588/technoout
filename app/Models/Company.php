<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Company extends Model
{
    public const PRIMARY_SLUG = 'viatech';

    protected $fillable = ['name', 'slug', 'is_active'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    protected static function booted(): void
    {
        static::created(fn (Company $company) => app(\App\Services\CompanyContext::class)->run($company->id,
            fn () => Branch::create(['code' => Branch::MAIN, 'name' => 'Main Branch'])));
    }

    public function users(): HasMany
    {
        return $this->hasMany(User::class);
    }

    public function isPrimary(): bool
    {
        return $this->slug === self::PRIMARY_SLUG;
    }
}
