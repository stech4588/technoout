<?php

namespace App\Models;

use App\Models\Concerns\OwnedByCompany;
use Illuminate\Database\Eloquent\Model;


class Warehouse extends Model
{
    use OwnedByCompany;
    use \App\Models\Concerns\OwnedByBranch;

    protected $guarded = [];
}
