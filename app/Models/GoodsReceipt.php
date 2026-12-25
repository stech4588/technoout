<?php

namespace App\Models;

use App\Models\Concerns\OwnedByCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class GoodsReceipt extends Model
{
    use OwnedByCompany;
    use \App\Models\Concerns\OwnedByBranch;

    protected $guarded = [];

    public function items(): HasMany { return $this->hasMany(GoodsReceiptItem::class); }
    public function order(): BelongsTo { return $this->belongsTo(PurchaseOrder::class, 'purchase_order_id'); }
    public function bill(): HasOne { return $this->hasOne(SupplierBill::class); }
}
