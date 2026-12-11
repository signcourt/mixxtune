<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * W281: the owner sees what an advance was for.
 * Two yes/no columns, both "no" for everything written before today, so no
 * note that was typed as team-only becomes visible by itself.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('recoupment_plans', 'note_for_owner')) {
            Schema::table('recoupment_plans', function (Blueprint $table) {
                $table->boolean('note_for_owner')->default(false);
            });
        }
        if (! Schema::hasColumn('recoupment_expenses', 'details_for_owner')) {
            Schema::table('recoupment_expenses', function (Blueprint $table) {
                $table->boolean('details_for_owner')->default(false);
            });
        }
    }

    public function down(): void
    {
        // nothing is removed
    }
};
