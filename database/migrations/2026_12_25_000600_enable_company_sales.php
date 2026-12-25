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
        foreach (['products' => ['slug', 'sku'], 'categories' => ['slug']] as $tableName => $columns) {
            Schema::table($tableName, function (Blueprint $table) use ($columns) {
                foreach ($columns as $column) {
                    $table->unique(['company_id', $column]);
                    $table->dropUnique([$column]);
                }
            });
        }

        DB::table('companies')->whereNotExists(fn ($query) => $query->selectRaw('1')->from('business_profiles')
            ->whereColumn('business_profiles.company_id', 'companies.id'))->eachById(function ($company) {
                DB::table('business_profiles')->insert([
                    'company_id' => $company->id,
                    'name' => $company->name,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            });

        Schema::table('business_profiles', fn (Blueprint $table) => $table->unique('company_id'));
        Schema::table('quotations', function (Blueprint $table) {
            $table->timestamp('approved_at')->nullable();
            $table->foreignId('prepared_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->boolean('requires_approval')->default(false);
        });

        $approval = Permission::findOrCreate('quotations.approve', 'web');
        Role::query()->where('name', 'Super Admin')->where('guard_name', 'web')->first()?->givePermissionTo($approval);
        $permissions = array_map(
            fn ($name) => Permission::findOrCreate($name, 'web'),
            ['business.manage', 'products.manage', 'inquiries.manage', 'quotations.manage', 'quotations.approve',
                'invoices.manage', 'invoices.approve', 'payments.manage', 'emails.manage'],
        );
        Role::findOrCreate('Company Admin', 'web')->givePermissionTo($permissions);
    }

    public function down(): void
    {
        $primary = DB::table('companies')->where('slug', 'viatech')->value('id');
        $hasNewData = DB::table('quotations')->where('requires_approval', true)->exists()
            || DB::table('products')->where('company_id', '!=', $primary)->exists()
            || DB::table('categories')->where('company_id', '!=', $primary)->exists();

        throw_if($hasNewData, RuntimeException::class, 'Restore a matching backup to roll back company sales data.');

        $role = Role::findByName('Company Admin', 'web');
        foreach (['business.manage', 'products.manage', 'inquiries.manage', 'quotations.manage', 'invoices.manage',
            'invoices.approve', 'payments.manage', 'emails.manage'] as $permission) {
            $role->revokePermissionTo($permission);
        }
        Permission::query()->where('name', 'quotations.approve')->where('guard_name', 'web')->first()?->delete();

        Schema::table('quotations', function (Blueprint $table) {
            $table->dropConstrainedForeignId('prepared_by');
            $table->dropConstrainedForeignId('approved_by');
            $table->dropColumn(['approved_at', 'requires_approval']);
        });
        Schema::table('business_profiles', fn (Blueprint $table) => $table->dropUnique(['company_id']));

        foreach (['products' => ['slug', 'sku'], 'categories' => ['slug']] as $tableName => $columns) {
            Schema::table($tableName, function (Blueprint $table) use ($columns) {
                foreach ($columns as $column) {
                    $table->unique($column);
                    $table->dropUnique(['company_id', $column]);
                }
            });
        }
    }
};
