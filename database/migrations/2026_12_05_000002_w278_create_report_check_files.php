<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/* W278 MIXXTUNE_REPORT_CHECK_FILES: reports uploaded only for checking. Kept apart from the money data -
   nothing here feeds report_rows, earnings, statements or wallets. */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('report_check_files')) {
            Schema::create('report_check_files', function (Blueprint $table) {
                $table->id();
                $table->string('company', 100)->index();
                $table->string('month', 7)->index();
                $table->string('original_name', 255);
                $table->string('stored_path', 255);
                $table->string('status', 30)->default('uploaded');
                $table->text('error')->nullable();
                $table->longText('headers')->nullable();
                $table->longText('mapping')->nullable();
                $table->unsignedInteger('lines_count')->default(0);
                $table->unsignedInteger('kept_count')->default(0);
                $table->decimal('total_amount', 24, 8)->default(0);
                $table->decimal('total_streams', 24, 4)->default(0);
                $table->string('currency', 10)->nullable();
                $table->unsignedInteger('reading')->default(0);
                $table->unsignedBigInteger('uploaded_by')->nullable();
                $table->timestamp('removed_at')->nullable();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('report_check_lines')) {
            Schema::create('report_check_lines', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('file_id');
                $table->unsignedInteger('reading')->default(1);
                $table->string('isrc', 40)->nullable();
                $table->string('store', 191)->nullable();
                $table->string('sale_month', 7)->nullable();
                $table->string('title', 255)->nullable();
                $table->string('artist', 255)->nullable();
                $table->string('label', 255)->nullable();
                $table->decimal('streams', 24, 4)->default(0);
                $table->decimal('amount', 24, 8)->default(0);
                $table->index(['file_id', 'store']);
                $table->index(['file_id', 'isrc']);
            });
        }
    }

    public function down(): void
    {
        /* kept on purpose: nothing is dropped */
    }
};
