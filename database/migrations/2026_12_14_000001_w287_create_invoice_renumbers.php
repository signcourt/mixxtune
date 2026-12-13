<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/* W287: a record of every invoice that got a new per-owner number (old number kept here, so it can be taken back). */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('invoice_renumbers')) {
            return;
        }
        Schema::create('invoice_renumbers', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('invoice_id')->index();
            $table->string('old_number', 60);
            $table->string('new_number', 60);
            $table->timestamp('undone_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        // nothing is removed
    }
};
