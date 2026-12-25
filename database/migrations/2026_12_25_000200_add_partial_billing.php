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
        Schema::create('quotation_fulfilments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('quotation_item_id')->constrained()->restrictOnDelete();
            $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->uuid('request_key');
            $table->string('reference', 100);
            $table->decimal('quantity', 12, 2);
            $table->timestamps();
            $table->unique(['quotation_item_id', 'request_key']);
        });

        Schema::table('invoices', function (Blueprint $table) {
            $table->uuid('billing_key')->nullable();
            $table->unique(['quotation_id', 'billing_key']);
            $table->dropUnique(['quotation_id']);
            $table->timestamp('approved_at')->nullable();
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('prepared_by')->nullable()->constrained('users')->nullOnDelete();
        });

        Schema::table('invoice_items', function (Blueprint $table) {
            $table->foreignId('quotation_item_id')->nullable()->constrained()->restrictOnDelete();
            $table->decimal('tax_amount', 14, 2)->nullable();
        });

        $approval = Permission::findOrCreate('invoices.approve', 'web');
        Role::query()->where('name', 'Super Admin')->where('guard_name', 'web')->first()?->givePermissionTo($approval);
    }

    public function down(): void
    {
        $hasPartialInvoices = DB::table('invoices')->whereNotNull('billing_key')->exists();
        throw_if($hasPartialInvoices, \RuntimeException::class, 'Restore the pre-migration backup to roll back recorded partial invoices.');

        Permission::query()->where('name', 'invoices.approve')->where('guard_name', 'web')->first()?->delete();

        Schema::table('invoice_items', function (Blueprint $table) {
            $table->dropConstrainedForeignId('quotation_item_id');
            $table->dropColumn('tax_amount');
        });
        Schema::table('invoices', function (Blueprint $table) {
            $table->unique('quotation_id');
            $table->dropUnique(['quotation_id', 'billing_key']);
            $table->dropConstrainedForeignId('approved_by');
            $table->dropConstrainedForeignId('prepared_by');
            $table->dropColumn(['billing_key', 'approved_at']);
        });
        Schema::dropIfExists('quotation_fulfilments');
    }
};
