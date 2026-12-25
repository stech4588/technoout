<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class SocialLink extends Model {
    use \App\Models\Concerns\OwnedByCompany;

    protected $guarded=[]; protected function casts(): array { return ['is_active'=>'boolean']; } }
