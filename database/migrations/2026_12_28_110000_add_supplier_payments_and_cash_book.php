<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('supplier_payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('purchase_id')->constrained()->cascadeOnDelete();
            $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->unsignedBigInteger('amount');
            $table->string('method', 20);
            $table->string('reference')->nullable();
            $table->date('paid_on')->index();
            $table->timestamps();
        });

        Schema::table('purchases', function (Blueprint $table) {
            $table->unsignedBigInteger('paid')->default(0)->after('credited');
        });

        // Bills already marked as paid were paid in one go, in full.
        foreach (DB::table('purchases')->whereNotNull('paid_on')->get() as $purchase) {
            $amount = max(0, $purchase->total - $purchase->credited);

            if ($amount === 0) {
                continue;
            }

            DB::table('supplier_payments')->insert([
                'purchase_id' => $purchase->id,
                'amount' => $amount,
                'method' => $purchase->paid_by ?? 'other',
                'paid_on' => $purchase->paid_on,
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            DB::table('purchases')->where('id', $purchase->id)->update(['paid' => $amount]);
        }

        Schema::create('cash_entries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('expense_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('recorded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->date('happened_on')->index();
            $table->string('direction', 3);
            $table->unsignedBigInteger('amount');
            $table->string('description');
            $table->timestamps();
        });

        Schema::table('invoice_items', function (Blueprint $table) {
            $table->foreignId('service_id')->nullable()->after('invoice_id')->constrained()->nullOnDelete();
        });

        // Invoices issued before this carried no link to the price list.
        // Each line is matched to the estimate line it was copied from.
        $lines = DB::table('invoice_items')
            ->join('invoices', 'invoices.id', '=', 'invoice_items.invoice_id')
            ->join('job_card_items', function ($join) {
                $join->on('job_card_items.job_card_id', '=', 'invoices.job_card_id')
                    ->on('job_card_items.description', '=', 'invoice_items.description')
                    ->on('job_card_items.kind', '=', 'invoice_items.kind');
            })
            ->whereNotNull('job_card_items.service_id')
            ->get(['invoice_items.id', 'job_card_items.service_id']);

        foreach ($lines as $line) {
            DB::table('invoice_items')->where('id', $line->id)->update(['service_id' => $line->service_id]);
        }
    }

    public function down(): void
    {
        Schema::table('invoice_items', function (Blueprint $table) {
            $table->dropConstrainedForeignId('service_id');
        });

        Schema::dropIfExists('cash_entries');

        Schema::table('purchases', function (Blueprint $table) {
            $table->dropColumn('paid');
        });

        Schema::dropIfExists('supplier_payments');
    }
};
