<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('equipment', function (Blueprint $table) {
            $table->id();
            $table->string('name', 100);
            $table->string('kind', 60)->nullable();
            $table->string('serial_number', 60)->nullable();
            $table->foreignId('bay_id')->nullable()->constrained()->nullOnDelete();
            $table->date('purchased_on')->nullable();
            $table->unsignedSmallInteger('check_interval_months')->nullable();
            $table->date('next_check_on')->nullable()->index();
            $table->text('notes')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('equipment_checks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('equipment_id')->constrained('equipment')->cascadeOnDelete();
            $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->date('done_on');
            $table->string('details');
            $table->string('done_by', 100)->nullable();
            $table->unsignedBigInteger('cost')->default(0);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('equipment_checks');
        Schema::dropIfExists('equipment');
    }
};
