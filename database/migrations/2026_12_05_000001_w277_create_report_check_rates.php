<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/* W277 MIXXTUNE_REPORT_CHECK: the super admin's own "should be" price per stream, one line per store */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('report_check_rates')) {
            return;
        }

        Schema::create('report_check_rates', function (Blueprint $table) {
            $table->id();
            $table->string('store_key', 191)->unique();
            $table->string('store_name', 191);
            $table->decimal('rate', 18, 8)->nullable();
            $table->unsignedBigInteger('updated_by')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        /* kept on purpose: nothing is dropped */
    }
};
