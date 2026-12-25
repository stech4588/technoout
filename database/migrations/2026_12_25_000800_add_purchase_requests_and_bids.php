<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('purchase_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->restrictOnDelete();
            $table->foreignId('warehouse_id')->constrained()->restrictOnDelete();
            $table->foreignId('requested_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('purchase_order_id')->nullable()->unique()->constrained()->restrictOnDelete();
            $table->string('number')->unique();
            $table->string('subject', 160);
            $table->string('currency', 3);
            $table->json('requested_items');
            $table->timestamp('approved_at')->nullable();
            $table->timestamps();
        });

        Schema::create('supplier_bids', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->restrictOnDelete();
            $table->foreignId('purchase_request_id')->constrained()->restrictOnDelete();
            $table->foreignId('vendor_id')->constrained()->restrictOnDelete();
            $table->string('reference', 100);
            $table->date('valid_until')->nullable();
            $table->unsignedInteger('lead_days')->nullable();
            $table->json('priced_items');
            $table->decimal('total', 14, 2);
            $table->timestamps();
            $table->unique(['purchase_request_id', 'vendor_id']);
        });
    }

    public function down(): void
    {
        throw_if(DB::table('purchase_requests')->exists(), RuntimeException::class,
            'Restore a matching backup to roll back recorded purchase requests.');
        Schema::dropIfExists('supplier_bids');
        Schema::dropIfExists('purchase_requests');
    }
};
