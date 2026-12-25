<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class InquiryItem extends Model {
    use \App\Models\Concerns\OwnedByCompany;

    protected $guarded=[]; public function inquiry(){ return $this->belongsTo(Inquiry::class); } public function product(){ return $this->belongsTo(Product::class); } }
