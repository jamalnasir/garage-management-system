<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // A payment may now be taken before there is an invoice: a deposit
        // belongs to the job card until the job is invoiced.
        Schema::table('payments', function (Blueprint $table) {
            $table->foreignId('invoice_id')->nullable()->change();
            $table->foreignId('job_card_id')->nullable()->after('invoice_id')->constrained()->restrictOnDelete();
            $table->string('gateway_reference')->nullable()->unique()->after('reference');
        });

        Schema::table('customers', function (Blueprint $table) {
            $table->unsignedSmallInteger('payment_terms_days')->nullable()->after('tax_number');
        });

        Schema::table('invoices', function (Blueprint $table) {
            $table->date('due_on')->nullable()->after('issued_at');
        });

        Schema::create('credit_notes', function (Blueprint $table) {
            $table->id();
            $table->string('number', 20)->nullable()->unique();
            $table->foreignId('invoice_id')->constrained()->restrictOnDelete();
            $table->foreignId('issued_by')->nullable()->constrained('users')->nullOnDelete();
            $table->unsignedBigInteger('amount');
            $table->unsignedBigInteger('tax')->default(0);
            $table->unsignedBigInteger('taxable')->default(0);
            $table->string('reason');
            $table->dateTime('issued_at');
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('credit_notes');

        Schema::table('invoices', function (Blueprint $table) {
            $table->dropColumn('due_on');
        });

        Schema::table('customers', function (Blueprint $table) {
            $table->dropColumn('payment_terms_days');
        });

        Schema::table('payments', function (Blueprint $table) {
            $table->dropUnique(['gateway_reference']);
            $table->dropConstrainedForeignId('job_card_id');
            $table->dropColumn('gateway_reference');
        });
    }
};
