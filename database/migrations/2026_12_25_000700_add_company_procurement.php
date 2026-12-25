<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('warehouses', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->restrictOnDelete();
            $table->string('code', 40);
            $table->string('name', 120);
            $table->timestamps();
            $table->unique(['company_id', 'code']);
        });

        Schema::create('purchase_orders', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->restrictOnDelete();
            $table->foreignId('vendor_id')->constrained()->restrictOnDelete();
            $table->foreignId('warehouse_id')->constrained()->restrictOnDelete();
            $table->foreignId('prepared_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('approved_at')->nullable();
            $table->uuid('request_key');
            $table->unique(['company_id', 'request_key']);
            $table->string('number')->unique();
            $table->string('currency', 3);
            $table->timestamps();
        });

        Schema::create('purchase_order_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->restrictOnDelete();
            $table->foreignId('purchase_order_id')->constrained()->restrictOnDelete();
            $table->foreignId('product_id')->constrained()->restrictOnDelete();
            $table->string('description');
            $table->decimal('quantity', 12, 2);
            $table->decimal('unit_cost', 14, 2);
            $table->timestamps();
            $table->unique(['purchase_order_id', 'product_id']);
        });

        Schema::create('goods_receipts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->restrictOnDelete();
            $table->foreignId('purchase_order_id')->constrained()->restrictOnDelete();
            $table->foreignId('warehouse_id')->constrained()->restrictOnDelete();
            $table->uuid('request_key');
            $table->unique(['purchase_order_id', 'request_key']);
            $table->string('number')->unique();
            $table->string('reference', 100);
            $table->timestamps();
        });

        Schema::create('goods_receipt_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->restrictOnDelete();
            $table->foreignId('goods_receipt_id')->constrained()->restrictOnDelete();
            $table->foreignId('purchase_order_item_id')->constrained()->restrictOnDelete();
            $table->foreignId('product_id')->constrained()->restrictOnDelete();
            $table->decimal('quantity', 12, 2);
            $table->decimal('unit_cost', 14, 2);
            $table->timestamps();
            $table->unique(['goods_receipt_id', 'purchase_order_item_id'], 'goods_receipt_order_item_unique');
        });

        Schema::create('supplier_bills', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->restrictOnDelete();
            $table->foreignId('vendor_id')->constrained()->restrictOnDelete();
            $table->foreignId('goods_receipt_id')->unique()->constrained()->restrictOnDelete();
            $table->string('reference', 100);
            $table->unique(['company_id', 'vendor_id', 'reference']);
            $table->decimal('total', 14, 2);
            $table->date('due_date')->nullable();
            $table->timestamps();
        });

        Schema::create('supplier_payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->restrictOnDelete();
            $table->foreignId('supplier_bill_id')->constrained()->restrictOnDelete();
            $table->uuid('request_key');
            $table->unique(['supplier_bill_id', 'request_key']);
            $table->decimal('amount', 14, 2);
            $table->string('reference', 120);
            $table->date('paid_at');
            $table->timestamps();
        });

        $permissions = array_map(fn ($name) => Permission::findOrCreate($name, 'web'), ['purchase.manage', 'purchase.approve']);
        foreach (['Super Admin', 'Company Admin'] as $role) {
            Role::query()->where('name', $role)->where('guard_name', 'web')->first()?->givePermissionTo($permissions);
        }
    }

    public function down(): void
    {
        foreach (['supplier_payments', 'supplier_bills', 'goods_receipt_items', 'goods_receipts',
            'purchase_order_items', 'purchase_orders', 'warehouses'] as $table) {
            throw_if(\Illuminate\Support\Facades\DB::table($table)->exists(), RuntimeException::class,
                'Restore a matching backup to roll back procurement records.');
        }
        Permission::whereIn('name', ['purchase.manage', 'purchase.approve'])->where('guard_name', 'web')->get()->each->delete();
        foreach (['supplier_payments', 'supplier_bills', 'goods_receipt_items', 'goods_receipts',
            'purchase_order_items', 'purchase_orders', 'warehouses'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
