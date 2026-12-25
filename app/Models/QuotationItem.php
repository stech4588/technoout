<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class QuotationItem extends Model {
    use \App\Models\Concerns\OwnedByCompany;

    protected $guarded=[]; public function quotation(){ return $this->belongsTo(Quotation::class); } }
