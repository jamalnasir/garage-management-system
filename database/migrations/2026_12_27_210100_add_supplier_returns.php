<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('purchase_items', function (Blueprint $table) {
            $table->decimal('returned', 10, 2)->default(0)->after('quantity');
        });

        Schema::table('purchases', function (Blueprint $table) {
            $table->unsignedBigInteger('credited')->default(0)->after('total');
        });
    }

    public function down(): void
    {
        Schema::table('purchases', function (Blueprint $table) {
            $table->dropColumn('credited');
        });

        Schema::table('purchase_items', function (Blueprint $table) {
            $table->dropColumn('returned');
        });
    }
};
