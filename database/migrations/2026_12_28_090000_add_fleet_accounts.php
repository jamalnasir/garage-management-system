<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('customers', function (Blueprint $table) {
            $table->boolean('is_fleet')->default(false)->after('is_insurer')->index();
            $table->string('contact_name')->nullable()->after('name');
            $table->unsignedBigInteger('credit_limit')->nullable()->after('payment_terms_days');
            $table->decimal('discount_percent', 5, 2)->default(0)->after('credit_limit');
            $table->boolean('requires_order_number')->default(false)->after('discount_percent');
        });

        Schema::table('vehicles', function (Blueprint $table) {
            $table->string('fleet_number', 30)->nullable()->after('registration');
            $table->string('driver_name')->nullable()->after('vin');
            $table->string('driver_phone', 30)->nullable()->after('driver_name');
        });

        Schema::table('job_cards', function (Blueprint $table) {
            $table->string('order_number', 60)->nullable()->after('number');
        });
    }

    public function down(): void
    {
        Schema::table('job_cards', function (Blueprint $table) {
            $table->dropColumn('order_number');
        });

        Schema::table('vehicles', function (Blueprint $table) {
            $table->dropColumn(['fleet_number', 'driver_name', 'driver_phone']);
        });

        Schema::table('customers', function (Blueprint $table) {
            $table->dropIndex(['is_fleet']);
            $table->dropColumn(['is_fleet', 'contact_name', 'credit_limit', 'discount_percent', 'requires_order_number']);
        });
    }
};
