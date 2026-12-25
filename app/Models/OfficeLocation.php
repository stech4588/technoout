<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class OfficeLocation extends Model {
    use \App\Models\Concerns\OwnedByCompany;

    protected $guarded=[]; protected function casts(): array { return ['is_primary'=>'boolean','is_active'=>'boolean']; } public function contacts(){ return $this->hasMany(ContactChannel::class); } }
