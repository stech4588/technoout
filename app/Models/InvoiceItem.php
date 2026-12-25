<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class InvoiceItem extends Model {
    use \App\Models\Concerns\OwnedByCompany;

    protected $guarded=[]; public function invoice(){ return $this->belongsTo(Invoice::class); } }
