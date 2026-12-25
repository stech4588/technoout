<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const TABLES = [
        'users', 'warehouses', 'inquiries', 'quotations', 'invoices', 'payments',
        'purchase_requests', 'purchase_orders', 'goods_receipts', 'supplier_bills',
    ];

    public function up(): void
    {
        Schema::create('branches', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->restrictOnDelete();
            $table->string('name', 120);
            $table->string('code', 40);
            $table->timestamps();
            $table->unique(['company_id', 'code']);
        });

        DB::table('companies')->eachById(fn ($company) => DB::table('branches')->insert([
            'company_id' => $company->id, 'code' => 'MAIN', 'name' => 'Main Branch',
            'created_at' => now(), 'updated_at' => now(),
        ]));

        foreach (self::TABLES as $tableName) {
            Schema::table($tableName, fn (Blueprint $table) => $table->foreignId('branch_id')->nullable()->constrained()->restrictOnDelete());
        }

        DB::table('branches')->eachById(function ($branch) {
            foreach (array_diff(self::TABLES, ['users']) as $tableName) {
                DB::table($tableName)->where('company_id', $branch->company_id)->update(['branch_id' => $branch->id]);
            }
            $staffRole = DB::table('roles')->where('name', 'Company Staff')->value('id');
            DB::table('users')->where('company_id', $branch->company_id)->whereIn('id', DB::table('model_has_roles')->select('model_id')
                ->where('model_type', 'App\\Models\\User')->where('role_id', $staffRole))->update(['branch_id' => $branch->id]);
        });
    }

    public function down(): void
    {
        throw_if(DB::table('branches')->where('code', '!=', 'MAIN')->exists(), RuntimeException::class,
            'Restore a matching backup before rolling back separately managed branches.');

        foreach (array_reverse(self::TABLES) as $tableName) {
            Schema::table($tableName, fn (Blueprint $table) => $table->dropConstrainedForeignId('branch_id'));
        }
        Schema::dropIfExists('branches');
    }
};
