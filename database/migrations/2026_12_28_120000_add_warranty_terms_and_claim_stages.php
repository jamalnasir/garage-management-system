<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('services', function (Blueprint $table) {
            $table->unsignedSmallInteger('warranty_months')->nullable()->after('price');
        });

        Schema::table('parts', function (Blueprint $table) {
            $table->unsignedSmallInteger('warranty_months')->nullable()->after('sell_price');
        });

        Schema::table('invoice_items', function (Blueprint $table) {
            $table->date('warranty_until')->nullable();
        });

        // Lines on invoices already issued share their invoice's guarantee.
        DB::table('invoice_items')->update([
            'warranty_until' => DB::raw('(select warranty_until from invoices where invoices.id = invoice_items.invoice_id)'),
        ]);

        Schema::table('job_cards', function (Blueprint $table) {
            $table->string('warranty_cause', 20)->nullable()->after('warranty_invoice_id');
            $table->text('warranty_notes')->nullable()->after('warranty_cause');
            $table->foreignId('warranty_supplier_id')->nullable()->after('warranty_notes')->constrained('suppliers')->nullOnDelete();
            $table->string('warranty_recovery', 20)->nullable()->after('warranty_supplier_id');
            $table->unsignedBigInteger('warranty_recovered')->default(0)->after('warranty_recovery');

            $table->string('claim_status', 20)->nullable()->after('claim_number');
            $table->string('assessor_name')->nullable()->after('claim_status');
            $table->string('assessor_phone', 30)->nullable()->after('assessor_name');
            $table->date('assessed_on')->nullable()->after('assessor_phone');
            $table->unsignedBigInteger('authorised_amount')->nullable()->after('assessed_on');
            $table->string('authorisation_reference', 60)->nullable()->after('authorised_amount');
        });

        DB::table('job_cards')->whereNotNull('insurer_id')->update(['claim_status' => 'reported']);
    }

    public function down(): void
    {
        Schema::table('job_cards', function (Blueprint $table) {
            $table->dropConstrainedForeignId('warranty_supplier_id');
            $table->dropColumn([
                'warranty_cause', 'warranty_notes', 'warranty_recovery', 'warranty_recovered',
                'claim_status', 'assessor_name', 'assessor_phone', 'assessed_on', 'authorised_amount', 'authorisation_reference',
            ]);
        });

        Schema::table('invoice_items', function (Blueprint $table) {
            $table->dropColumn('warranty_until');
        });

        Schema::table('parts', function (Blueprint $table) {
            $table->dropColumn('warranty_months');
        });

        Schema::table('services', function (Blueprint $table) {
            $table->dropColumn('warranty_months');
        });
    }
};
