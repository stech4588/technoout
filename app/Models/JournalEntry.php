<?php

namespace App\Models;

use App\Models\Concerns\OwnedByCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class JournalEntry extends Model
{
    use OwnedByCompany;

    protected $guarded = [];

    public function lines(): HasMany
    {
        return $this->hasMany(JournalLine::class);
    }
}
