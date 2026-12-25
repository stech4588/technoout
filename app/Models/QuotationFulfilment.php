<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class QuotationFulfilment extends Model
{
    use \App\Models\Concerns\OwnedByCompany;

    protected $fillable = ['quotation_item_id', 'recorded_by', 'request_key', 'reference', 'quantity'];
}
