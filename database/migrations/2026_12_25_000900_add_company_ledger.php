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
        Schema::create('journal_entries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->restrictOnDelete();
            $table->string('source_type', 40);
            $table->unsignedBigInteger('source_id');
            $table->string('event', 40);
            $table->string('reference', 120);
            $table->string('currency', 3);
            $table->date('posting_date');
            $table->timestamps();
            $table->unique(['company_id', 'source_type', 'source_id', 'event'], 'company_source_event_unique');
        });

        Schema::create('journal_lines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->restrictOnDelete();
            $table->foreignId('journal_entry_id')->constrained()->restrictOnDelete();
            $table->string('account', 40);
            $table->unsignedBigInteger('debit_minor')->default(0);
            $table->unsignedBigInteger('credit_minor')->default(0);
            $table->timestamps();
        });

        Schema::table('invoices', function (Blueprint $table) {
            $table->timestamp('issued_at')->nullable();
            $table->foreignId('issued_by')->nullable()->constrained('users')->nullOnDelete();
        });

        $permission = Permission::findOrCreate('ledger.view', 'web');
        Role::query()->whereIn('name', ['Super Admin', 'Company Admin', 'Accounts'])->where('guard_name', 'web')
            ->get()->each(fn (Role $role) => $role->givePermissionTo($permission));
    }

    public function down(): void
    {
        throw_if(DB::table('journal_entries')->exists(), RuntimeException::class, 'Restore a matching backup to roll back recorded journal entries.');
        Permission::where('name', 'ledger.view')->where('guard_name', 'web')->first()?->delete();
        Schema::table('invoices', function (Blueprint $table) {
            $table->dropConstrainedForeignId('issued_by');
            $table->dropColumn('issued_at');
        });
        Schema::dropIfExists('journal_lines');
        Schema::dropIfExists('journal_entries');
    }
};
