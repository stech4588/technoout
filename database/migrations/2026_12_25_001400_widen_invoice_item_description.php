<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('invoice_items', fn (Blueprint $table) => $table->text('description')->change());
    }

    public function down(): void
    {
        if (DB::table('invoice_items')->whereRaw('length(description) > 255')->exists()) {
            throw new RuntimeException('Invoice descriptions longer than 255 characters must be preserved before rollback.');
        }

        Schema::table('invoice_items', fn (Blueprint $table) => $table->string('description')->change());
    }
};
