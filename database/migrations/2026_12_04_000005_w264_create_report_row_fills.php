<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * W264: a record of every missing detail that was filled into a stored report line
 * (which line, which field, which value) - so a fill can always be undone.
 */
return new class extends Migration {
    public function up(): void
    {
        if (Schema::hasTable('report_row_fills')) {
            return;
        }

        Schema::create('report_row_fills', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('report_row_id')->index();
            $table->string('field', 30);
            $table->string('value', 255);
            $table->timestamp('created_at')->nullable();
            $table->timestamp('undone_at')->nullable();
        });
    }

    public function down(): void
    {
        /* kept: it is the undo record */
    }
};
