<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/* W279 MIXXTUNE_PAYOUT_DESK: which office staff may see approved payouts and enter the bank reference */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('office_payout_desk')) {
            return;
        }

        Schema::create('office_payout_desk', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id')->unique();
            $table->boolean('active')->default(true);
            $table->unsignedBigInteger('granted_by')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        /* kept on purpose: nothing is dropped */
    }
};
