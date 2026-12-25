<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', fn (Blueprint $table) => $table->softDeletes());
    }

    public function down(): void
    {
        if (DB::table('users')->whereNotNull('deleted_at')->exists()) {
            throw new RuntimeException('Resolve archived users before removing the deletion marker.');
        }

        Schema::table('users', fn (Blueprint $table) => $table->dropSoftDeletes());
    }
};

