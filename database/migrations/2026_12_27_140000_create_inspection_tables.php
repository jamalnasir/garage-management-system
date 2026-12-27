<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('job_cards', function (Blueprint $table) {
            $table->unsignedTinyInteger('fuel_level')->nullable()->after('odometer');
            $table->json('damage_marks')->nullable()->after('fuel_level');
            $table->text('check_in_notes')->nullable()->after('damage_marks');
            $table->dateTime('customer_signed_at')->nullable()->after('check_in_notes');
        });

        Schema::create('inspections', function (Blueprint $table) {
            $table->id();
            $table->foreignId('job_card_id')->unique()->constrained()->cascadeOnDelete();
            $table->foreignId('inspected_by')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('completed_at')->nullable();
            $table->timestamps();
        });

        Schema::create('inspection_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('inspection_id')->constrained()->cascadeOnDelete();
            $table->unsignedSmallInteger('position');
            $table->string('label');
            $table->string('rating', 12)->nullable();
            $table->text('note')->nullable();
        });

        Schema::create('photos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('job_card_id')->constrained()->cascadeOnDelete();
            $table->foreignId('inspection_item_id')->nullable()->constrained()->cascadeOnDelete();
            $table->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('kind', 12);
            $table->string('path');
            $table->timestamps();
        });

        Schema::create('quality_checks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('job_card_id')->unique()->constrained()->cascadeOnDelete();
            $table->foreignId('checked_by')->nullable()->constrained('users')->nullOnDelete();
            $table->json('results');
            $table->text('notes')->nullable();
            $table->dateTime('passed_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('quality_checks');
        Schema::dropIfExists('photos');
        Schema::dropIfExists('inspection_items');
        Schema::dropIfExists('inspections');

        Schema::table('job_cards', function (Blueprint $table) {
            $table->dropColumn(['fuel_level', 'damage_marks', 'check_in_notes', 'customer_signed_at']);
        });
    }
};
