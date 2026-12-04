<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * W249 MIXXTUNE_OFFICE_STAFF_REMOVE
 * A staff member "deleted" from the office is taken off every list and can never log in again,
 * but the row stays so attendance / payroll / audit history keeps pointing at a real person.
 * One new nullable column. Nothing existing is changed.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasColumn('users', 'office_removed_at')) {
            Schema::table('users', function (Blueprint $table) {
                $table->timestamp('office_removed_at')->nullable();
            });
        }
    }

    public function down(): void
    {
        /* kept on purpose */
    }
};
