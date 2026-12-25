<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class BusinessProfile extends Model {
    use \App\Models\Concerns\OwnedByCompany;

    protected $guarded=[]; protected function casts(): array { return ['default_tax_rate'=>'decimal:2']; } }
