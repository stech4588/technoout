<?php

namespace App\Models;

use App\Models\Concerns\OwnedByCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SupplierBid extends Model
{
    use OwnedByCompany;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['priced_items' => 'array', 'valid_until' => 'date:Y-m-d', 'total' => 'decimal:2'];
    }

    public function vendor(): BelongsTo
    {
        return $this->belongsTo(Vendor::class);
    }
}
