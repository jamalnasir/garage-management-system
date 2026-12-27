<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('bays', function (Blueprint $table) {
            $table->id();
            $table->string('name', 60)->unique();
            $table->string('notes')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::table('job_cards', function (Blueprint $table) {
            $table->foreignId('bay_id')->nullable()->after('technician_id')->constrained()->nullOnDelete();
            $table->dateTime('planned_start')->nullable()->after('promised_at')->index();
            $table->decimal('planned_hours', 5, 2)->nullable()->after('planned_start');
        });

        Schema::table('appointments', function (Blueprint $table) {
            $table->foreignId('bay_id')->nullable()->after('job_card_id')->constrained()->nullOnDelete();
            $table->decimal('planned_hours', 5, 2)->nullable()->after('scheduled_at');
        });
    }

    public function down(): void
    {
        Schema::table('appointments', function (Blueprint $table) {
            $table->dropConstrainedForeignId('bay_id');
            $table->dropColumn('planned_hours');
        });

        Schema::table('job_cards', function (Blueprint $table) {
            $table->dropConstrainedForeignId('bay_id');
            $table->dropIndex(['planned_start']);
            $table->dropColumn(['planned_start', 'planned_hours']);
        });

        Schema::dropIfExists('bays');
    }
};
