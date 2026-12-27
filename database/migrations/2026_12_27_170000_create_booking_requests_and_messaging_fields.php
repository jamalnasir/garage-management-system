<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('booking_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('appointment_id')->nullable()->constrained()->nullOnDelete();
            $table->string('name');
            $table->string('phone', 30);
            $table->string('email')->nullable();
            $table->string('registration', 20);
            $table->string('make', 60);
            $table->string('model', 60);
            $table->dateTime('preferred_at');
            $table->string('reason');
            $table->string('status', 12)->default('pending')->index();
            $table->timestamps();
        });

        Schema::table('customers', function (Blueprint $table) {
            $table->boolean('accepts_messages')->default(true)->after('email');
        });

        Schema::table('job_cards', function (Blueprint $table) {
            $table->dateTime('review_requested_at')->nullable()->after('closed_at');
        });
    }

    public function down(): void
    {
        Schema::table('job_cards', function (Blueprint $table) {
            $table->dropColumn('review_requested_at');
        });

        Schema::table('customers', function (Blueprint $table) {
            $table->dropColumn('accepts_messages');
        });

        Schema::dropIfExists('booking_requests');
    }
};
