<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('services', function (Blueprint $table) {
            $table->string('category', 60)->nullable()->after('name')->index();
        });

        Schema::table('parts', function (Blueprint $table) {
            $table->string('oem_number', 60)->nullable()->after('sku')->index();
            $table->string('alternative_numbers')->nullable()->after('oem_number');
            $table->string('barcode', 60)->nullable()->after('alternative_numbers')->unique();
        });
    }

    public function down(): void
    {
        Schema::table('parts', function (Blueprint $table) {
            $table->dropUnique(['barcode']);
            $table->dropIndex(['oem_number']);
            $table->dropColumn(['oem_number', 'alternative_numbers', 'barcode']);
        });

        Schema::table('services', function (Blueprint $table) {
            $table->dropIndex(['category']);
            $table->dropColumn('category');
        });
    }
};
