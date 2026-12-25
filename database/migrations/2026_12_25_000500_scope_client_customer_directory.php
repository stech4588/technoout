<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('customers', function (Blueprint $table) {
            $table->unique(['company_id', 'email_normalized']);
            $table->dropUnique(['email_normalized']);
        });

        $permission = Permission::findOrCreate('customers.manage', 'web');
        Role::findOrCreate('Company Admin', 'web')->givePermissionTo($permission);
    }

    public function down(): void
    {
        throw_if(DB::table('customers')->select('email_normalized')->groupBy('email_normalized')
            ->havingRaw('COUNT(*) > 1')->exists(), RuntimeException::class,
            'Restore the pre-migration backup to roll back separately owned customer records.');

        Schema::table('customers', function (Blueprint $table) {
            $table->unique('email_normalized');
            $table->dropUnique(['company_id', 'email_normalized']);
        });

        Permission::query()->where('name', 'customers.manage')->where('guard_name', 'web')->first()?->delete();
    }
};
