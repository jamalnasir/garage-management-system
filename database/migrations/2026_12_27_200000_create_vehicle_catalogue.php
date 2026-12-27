<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('vehicle_makes', function (Blueprint $table) {
            $table->id();
            $table->string('name', 60)->unique();
            $table->timestamps();
        });

        Schema::create('vehicle_models', function (Blueprint $table) {
            $table->id();
            $table->foreignId('vehicle_make_id')->constrained()->cascadeOnDelete();
            $table->string('name', 60);
            $table->string('vehicle_type', 20)->nullable();
            $table->timestamps();

            $table->unique(['vehicle_make_id', 'name']);
        });

        // A version is one engine or trim of a model, such as "1.6 TDI 105 hp".
        Schema::create('vehicle_versions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('vehicle_model_id')->constrained()->cascadeOnDelete();
            $table->string('name', 80);
            $table->unsignedSmallInteger('year_from')->nullable();
            $table->unsignedSmallInteger('year_to')->nullable();
            $table->string('fuel_type', 20)->nullable();
            $table->timestamps();

            $table->unique(['vehicle_model_id', 'name']);
        });

        Schema::table('vehicles', function (Blueprint $table) {
            $table->string('version', 80)->nullable()->after('model');
            $table->string('vehicle_type', 20)->nullable()->after('version');
            $table->string('fuel_type', 20)->nullable()->after('vehicle_type');
            $table->string('transmission', 20)->nullable()->after('fuel_type');
        });
    }

    public function down(): void
    {
        Schema::table('vehicles', function (Blueprint $table) {
            $table->dropColumn(['version', 'vehicle_type', 'fuel_type', 'transmission']);
        });

        Schema::dropIfExists('vehicle_versions');
        Schema::dropIfExists('vehicle_models');
        Schema::dropIfExists('vehicle_makes');
    }
};
