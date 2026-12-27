<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The lists and reports filter and sort on these dates. Without an index
 * each one reads the whole table, which is slow after a few years of work.
 */
return new class extends Migration
{
    private const COLUMNS = [
        'invoices' => ['issued_at', 'due_on'],
        'payments' => ['paid_at'],
        'credit_notes' => ['issued_at'],
        'job_cards' => ['closed_at', 'created_at', 'promised_at'],
        'time_entries' => ['started_at'],
        'contracts' => ['created_at'],
    ];

    public function up(): void
    {
        foreach (self::COLUMNS as $name => $columns) {
            Schema::table($name, function (Blueprint $table) use ($columns) {
                foreach ($columns as $column) {
                    $table->index($column);
                }
            });
        }
    }

    public function down(): void
    {
        foreach (self::COLUMNS as $name => $columns) {
            Schema::table($name, function (Blueprint $table) use ($columns) {
                foreach ($columns as $column) {
                    $table->dropIndex([$column]);
                }
            });
        }
    }
};
