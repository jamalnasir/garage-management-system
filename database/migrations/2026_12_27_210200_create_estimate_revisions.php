<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('estimate_revisions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('job_card_id')->constrained()->cascadeOnDelete();
            $table->foreignId('sent_by')->nullable()->constrained('users')->nullOnDelete();
            $table->unsignedSmallInteger('number');
            $table->json('lines');
            $table->unsignedBigInteger('total');
            $table->date('valid_until');
            $table->string('sent_to')->nullable();
            $table->timestamps();

            $table->unique(['job_card_id', 'number']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('estimate_revisions');
    }
};
