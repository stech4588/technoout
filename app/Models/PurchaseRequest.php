<?php

namespace App\Models;

use App\Models\Concerns\OwnedByCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PurchaseRequest extends Model
{
    use OwnedByCompany;
    use \App\Models\Concerns\OwnedByBranch;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['requested_items' => 'array', 'approved_at' => 'datetime'];
    }

    public function bids(): HasMany
    {
        return $this->hasMany(SupplierBid::class);
    }
}
