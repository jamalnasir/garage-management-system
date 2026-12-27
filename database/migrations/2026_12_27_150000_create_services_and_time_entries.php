<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('services', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->decimal('hours', 5, 2)->default(0);
            $table->unsignedBigInteger('price');
            $table->boolean('taxable')->default(true);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('part_service', function (Blueprint $table) {
            $table->id();
            $table->foreignId('service_id')->constrained()->cascadeOnDelete();
            $table->foreignId('part_id')->constrained()->cascadeOnDelete();
            $table->decimal('quantity', 8, 2)->default(1);

            $table->unique(['service_id', 'part_id']);
        });

        Schema::table('job_card_items', function (Blueprint $table) {
            $table->foreignId('service_id')->nullable()->after('part_id')->constrained()->nullOnDelete();
            $table->decimal('hours', 6, 2)->nullable()->after('quantity');
        });

        Schema::table('invoice_items', function (Blueprint $table) {
            $table->decimal('hours', 7, 2)->default(0)->after('quantity');
        });

        Schema::create('time_entries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('job_card_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->dateTime('started_at');
            $table->dateTime('ended_at')->nullable();
            $table->unsignedInteger('minutes')->nullable();
            $table->timestamps();

            $table->index(['user_id', 'ended_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('time_entries');

        Schema::table('invoice_items', function (Blueprint $table) {
            $table->dropColumn('hours');
        });

        Schema::table('job_card_items', function (Blueprint $table) {
            $table->dropConstrainedForeignId('service_id');
            $table->dropColumn('hours');
        });

        Schema::dropIfExists('part_service');
        Schema::dropIfExists('services');
    }
};
