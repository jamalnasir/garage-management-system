<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('packages', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('description')->nullable();
            $table->unsignedBigInteger('price');
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('package_service', function (Blueprint $table) {
            $table->id();
            $table->foreignId('package_id')->constrained()->cascadeOnDelete();
            $table->foreignId('service_id')->constrained()->cascadeOnDelete();

            $table->unique(['package_id', 'service_id']);
        });

        Schema::create('contract_plans', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('description')->nullable();
            $table->unsignedBigInteger('price');
            $table->unsignedSmallInteger('months');
            $table->boolean('covers_parts')->default(false);
            $table->boolean('taxable')->default(true);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('contract_plan_service', function (Blueprint $table) {
            $table->id();
            $table->foreignId('contract_plan_id')->constrained()->cascadeOnDelete();
            $table->foreignId('service_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('quantity')->default(1);

            $table->unique(['contract_plan_id', 'service_id']);
        });

        Schema::create('contracts', function (Blueprint $table) {
            $table->id();
            $table->string('number', 20)->nullable()->unique();
            $table->foreignId('customer_id')->constrained()->restrictOnDelete();
            $table->foreignId('vehicle_id')->constrained()->restrictOnDelete();
            $table->foreignId('contract_plan_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('sold_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('name');
            $table->date('starts_on');
            $table->date('ends_on')->index();
            $table->unsignedBigInteger('price');
            $table->unsignedBigInteger('tax')->default(0);
            $table->unsignedBigInteger('total');
            $table->boolean('covers_parts')->default(false);
            $table->dateTime('cancelled_at')->nullable();
            $table->string('notes')->nullable();
            $table->timestamps();
        });

        Schema::create('contract_services', function (Blueprint $table) {
            $table->id();
            $table->foreignId('contract_id')->constrained()->cascadeOnDelete();
            $table->foreignId('service_id')->nullable()->constrained()->nullOnDelete();
            $table->string('name');
            $table->unsignedSmallInteger('quantity');
            $table->unsignedSmallInteger('used')->default(0);
            $table->timestamps();
        });

        Schema::table('job_card_items', function (Blueprint $table) {
            $table->foreignId('contract_service_id')->nullable()->after('service_id')->constrained()->nullOnDelete();
        });

        Schema::table('payments', function (Blueprint $table) {
            $table->foreignId('contract_id')->nullable()->after('job_card_id')->constrained()->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('payments', function (Blueprint $table) {
            $table->dropConstrainedForeignId('contract_id');
        });

        Schema::table('job_card_items', function (Blueprint $table) {
            $table->dropConstrainedForeignId('contract_service_id');
        });

        Schema::dropIfExists('contract_services');
        Schema::dropIfExists('contracts');
        Schema::dropIfExists('contract_plan_service');
        Schema::dropIfExists('contract_plans');
        Schema::dropIfExists('package_service');
        Schema::dropIfExists('packages');
    }
};
