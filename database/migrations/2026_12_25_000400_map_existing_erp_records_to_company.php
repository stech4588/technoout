<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const TABLES = [
        'business_profiles', 'office_locations', 'contact_channels', 'social_links',
        'bank_accounts', 'categories', 'products', 'content_pages', 'customers',
        'inquiries', 'inquiry_items', 'quotations', 'quotation_items',
        'quotation_fulfilments', 'invoices', 'invoice_items', 'payments', 'email_messages',
    ];

    public function up(): void
    {
        $companyId = DB::table('companies')->where('slug', 'viatech')->value('id');
        throw_if(!$companyId, RuntimeException::class, 'The ViaTech workspace must exist before mapping ERP records.');

        foreach (self::TABLES as $tableName) {
            Schema::table($tableName, function (Blueprint $table) use ($companyId) {
                $table->foreignId('company_id')->default($companyId)->constrained()->restrictOnDelete();
            });
        }
    }

    public function down(): void
    {
        $companyId = DB::table('companies')->where('slug', 'viatech')->value('id');

        foreach (self::TABLES as $tableName) {
            throw_if(DB::table($tableName)->where('company_id', '!=', $companyId)->exists(), RuntimeException::class,
                'Restore the previous schema with its matching backup after client records exist.');
        }

        foreach (array_reverse(self::TABLES) as $tableName) {
            Schema::table($tableName, function (Blueprint $table) {
                $table->dropConstrainedForeignId('company_id');
            });
        }
    }
};
