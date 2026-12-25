<?php

namespace App\Models;

use App\Models\Concerns\OwnedByCompany;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class SupplierBill extends Model
{
    use OwnedByCompany;
    use \App\Models\Concerns\OwnedByBranch;

    protected $guarded = [];

    public function payments(): HasMany { return $this->hasMany(SupplierPayment::class); }
    public function receipt(): BelongsTo { return $this->belongsTo(GoodsReceipt::class, 'goods_receipt_id'); }
}
