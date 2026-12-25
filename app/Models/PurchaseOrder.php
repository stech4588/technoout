<?php

namespace App\Models;

use App\Models\Concerns\OwnedByCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PurchaseOrder extends Model
{
    use OwnedByCompany;
    use \App\Models\Concerns\OwnedByBranch;

    protected $guarded = [];

    public function items(): HasMany { return $this->hasMany(PurchaseOrderItem::class); }
    public function vendor(): BelongsTo { return $this->belongsTo(Vendor::class); }
    public function warehouse(): BelongsTo { return $this->belongsTo(Warehouse::class); }
    public function receipts(): HasMany { return $this->hasMany(GoodsReceipt::class); }
}
