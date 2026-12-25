<?php

namespace App\Models;

use App\Models\Concerns\OwnedByCompany;
use Illuminate\Database\Eloquent\Model;

class Branch extends Model
{
    use OwnedByCompany;

    public const MAIN = 'MAIN';

    protected $guarded = [];

    public static function mainId(int $companyId): int
    {
        return (int) static::where('company_id', $companyId)->where('code', self::MAIN)->firstOrFail()->id;
    }
}
