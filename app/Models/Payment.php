<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class Payment extends Model {
    use \App\Models\Concerns\OwnedByCompany;
    use \App\Models\Concerns\OwnedByBranch;

    protected $guarded=[]; protected function casts(): array { return ['paid_at'=> 'date:Y-m-d','reversed_at'=>'datetime','amount'=>'decimal:2']; } public function invoice(){ return $this->belongsTo(Invoice::class); } }
