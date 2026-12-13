<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/* W288: the record of every corrected manual adjustment (what it was, what it became, who did it). Rows are only added. */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('financial_adjustment_edits')) {
            return;
        }
        Schema::create('financial_adjustment_edits', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('financial_adjustment_id')->index();
            $table->unsignedBigInteger('wallet_transaction_id')->index();
            $table->unsignedBigInteger('wallet_id')->index();
            $table->decimal('old_amount', 18, 8);
            $table->decimal('new_amount', 18, 8);
            $table->text('old_reason')->nullable();
            $table->text('new_reason')->nullable();
            $table->decimal('wallet_balance_before', 18, 8);
            $table->decimal('wallet_balance_after', 18, 8);
            $table->json('rows_before')->nullable();   // id => [balance_before, balance_after] of every entry that was shifted
            $table->unsignedBigInteger('edited_by')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        // nothing is removed
    }
};
