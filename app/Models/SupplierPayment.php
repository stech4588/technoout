<?php

namespace App\Models;

use App\Models\Concerns\OwnedByCompany;
use Illuminate\Database\Eloquent\Model;


class SupplierPayment extends Model
{
    use OwnedByCompany;

    protected $guarded = [];
}
