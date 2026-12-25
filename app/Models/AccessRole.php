<?php

namespace App\Models;

use App\Models\Concerns\OwnedByCompany;
use Illuminate\Database\Eloquent\Model;

class AccessRole extends Model
{
    use OwnedByCompany;

    protected $fillable = ['name', 'grants'];

    protected $casts = ['grants' => 'array'];

    public function members()
    {
        return $this->hasMany(User::class);
    }
}
