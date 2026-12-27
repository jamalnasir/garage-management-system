<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('settings', function (Blueprint $table) {
            $table->string('key', 60)->primary();
            $table->text('value')->nullable();
        });

        Schema::table('customers', function (Blueprint $table) {
            $table->string('tax_number', 40)->nullable()->after('address');
        });

        Schema::table('job_card_items', function (Blueprint $table) {
            $table->boolean('taxable')->default(true)->after('unit_cost');
        });

        Schema::table('invoice_items', function (Blueprint $table) {
            $table->boolean('taxable')->default(true)->after('cost');
        });

        Schema::table('invoices', function (Blueprint $table) {
            $table->string('tax_label', 30)->default('Tax')->after('discount');
            $table->boolean('tax_inclusive')->default(false)->after('tax_rate');
            $table->unsignedBigInteger('taxable')->default(0)->after('tax_inclusive');
            $table->string('seller_tax_number', 40)->nullable()->after('total');
        });
    }

    public function down(): void
    {
        Schema::table('invoices', function (Blueprint $table) {
            $table->dropColumn(['tax_label', 'tax_inclusive', 'taxable', 'seller_tax_number']);
        });

        Schema::table('invoice_items', function (Blueprint $table) {
            $table->dropColumn('taxable');
        });

        Schema::table('job_card_items', function (Blueprint $table) {
            $table->dropColumn('taxable');
        });

        Schema::table('customers', function (Blueprint $table) {
            $table->dropColumn('tax_number');
        });

        Schema::dropIfExists('settings');
    }
};
