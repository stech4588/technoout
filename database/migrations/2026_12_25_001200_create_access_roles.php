<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('access_roles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->constrained()->restrictOnDelete();
            $table->string('name', 80);
            $table->json('grants');
            $table->timestamps();
            $table->unique(['company_id', 'name']);
        });
        Schema::table('users', function (Blueprint $table) {
            $table->foreignId('access_role_id')->nullable()->constrained('access_roles')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        if (DB::table('users')->whereNotNull('access_role_id')->exists()) {
            throw new RuntimeException('Reassign custom roles before rollback.');
        }
        Schema::table('users', fn (Blueprint $table) => $table->dropConstrainedForeignId('access_role_id'));
        Schema::dropIfExists('access_roles');
    }
};
