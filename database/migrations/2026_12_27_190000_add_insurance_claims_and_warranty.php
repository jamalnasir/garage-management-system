<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('customers', function (Blueprint $table) {
            $table->boolean('is_insurer')->default(false)->after('payment_terms_days');
        });

        Schema::table('job_cards', function (Blueprint $table) {
            $table->foreignId('insurer_id')->nullable()->after('technician_id')->constrained('customers')->nullOnDelete();
            $table->string('claim_number', 60)->nullable()->after('insurer_id');
            $table->unsignedBigInteger('excess')->default(0)->after('claim_number');
        });

        // An insurance job produces two invoices: the insurer's, and one to
        // the vehicle owner for the policy excess. The index is added first
        // because the foreign key needs one once the unique index goes.
        Schema::table('invoices', function (Blueprint $table) {
            $table->index('job_card_id');
        });

        Schema::table('invoices', function (Blueprint $table) {
            $table->dropUnique(['job_card_id']);
            $table->string('kind', 12)->default('standard')->after('number');
            $table->string('claim_number', 60)->nullable()->after('kind');
            $table->unsignedBigInteger('excess_deducted')->default(0)->after('total');
            $table->date('warranty_until')->nullable()->after('due_on');
        });

        Schema::table('job_cards', function (Blueprint $table) {
            $table->foreignId('warranty_invoice_id')->nullable()->after('excess')->constrained('invoices')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('job_cards', function (Blueprint $table) {
            $table->dropConstrainedForeignId('warranty_invoice_id');
            $table->dropConstrainedForeignId('insurer_id');
            $table->dropColumn(['claim_number', 'excess']);
        });

        Schema::table('invoices', function (Blueprint $table) {
            $table->dropColumn(['kind', 'claim_number', 'excess_deducted', 'warranty_until']);
            $table->unique('job_card_id');
        });

        Schema::table('invoices', function (Blueprint $table) {
            $table->dropIndex(['job_card_id']);
        });

        Schema::table('customers', function (Blueprint $table) {
            $table->dropColumn('is_insurer');
        });
    }
};
