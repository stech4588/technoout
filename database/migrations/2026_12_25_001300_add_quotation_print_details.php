<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('quotations', function (Blueprint $table) {
            $table->json('print_details')->nullable();
        });
        Schema::table('quotation_items', function (Blueprint $table) {
            $table->string('unit', 20)->nullable();
            $table->text('description')->change();
        });
    }

    public function down(): void
    {
        if (DB::table('quotation_items')->whereRaw('length(description) > 255')->exists()) {
            throw new RuntimeException('Quotation descriptions longer than 255 characters must be preserved before rollback.');
        }

        Schema::table('quotation_items', function (Blueprint $table) {
            $table->string('description')->change();
            $table->dropColumn('unit');
        });
        Schema::table('quotations', fn (Blueprint $table) => $table->dropColumn('print_details'));
    }
};
