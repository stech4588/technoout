<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Role;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('companies', function (Blueprint $table) {
            $table->id();
            $table->string('name', 190);
            $table->string('slug', 100)->unique();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        $companyId = DB::table('companies')->insertGetId([
            'name' => DB::table('business_profiles')->value('name') ?: 'ViaTech',
            'slug' => 'viatech',
            'is_active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        Schema::table('users', function (Blueprint $table) use ($companyId) {
            $table->foreignId('company_id')->default($companyId)->constrained()->restrictOnDelete();
        });

        Schema::table('vendors', function (Blueprint $table) use ($companyId) {
            $table->foreignId('company_id')->default($companyId)->constrained()->restrictOnDelete();
            $table->unique(['company_id', 'code']);
            $table->dropUnique(['code']);
        });

        Role::findOrCreate('Company Admin', 'web');
        Role::findOrCreate('Company Staff', 'web');
    }

    public function down(): void
    {
        throw_if(DB::table('companies')->where('slug', '!=', 'viatech')->exists(), RuntimeException::class,
            'Restore the pre-migration backup to roll back provisioned companies.');

        Role::query()->whereIn('name', ['Company Admin', 'Company Staff'])->where('guard_name', 'web')->get()->each->delete();

        Schema::table('vendors', function (Blueprint $table) {
            $table->dropForeign(['company_id']);
            $table->dropUnique(['company_id', 'code']);
            $table->dropColumn('company_id');
            $table->unique('code');
        });

        Schema::table('users', function (Blueprint $table) {
            $table->dropConstrainedForeignId('company_id');
        });

        Schema::dropIfExists('companies');
    }
};
