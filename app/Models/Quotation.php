<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class Quotation extends Model {
    use \App\Models\Concerns\OwnedByCompany;
    use \App\Models\Concerns\OwnedByBranch;

    protected $guarded=[]; protected function casts(): array { return ['business_snapshot'=>'array','print_details'=>'array','issue_date'=> 'date:Y-m-d','expires_at'=> 'date:Y-m-d','sent_at'=>'datetime','viewed_at'=>'datetime','responded_at'=>'datetime','subtotal'=>'decimal:2','discount'=>'decimal:2','tax'=>'decimal:2','total'=>'decimal:2']; } public function items(){ return $this->hasMany(QuotationItem::class); } public function inquiry(){return $this->belongsTo(Inquiry::class);} public function invoice(){return $this->hasOne(Invoice::class);} public function emailMessages(){return $this->morphMany(EmailMessage::class,'emailable');} }
