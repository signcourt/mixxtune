<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * W251 MIXXTUNE_WORK_CLOCK
 * The staff work clock: stretches of the day in which the keyboard / mouse was in use ("active"),
 * was not ("idle") or the staff member was on a break. One new table. Nothing existing is touched.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('office_activity_segments')) {
            Schema::create('office_activity_segments', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('user_id');
                $table->date('work_date');
                $table->string('state', 10); /* active | idle | break */
                $table->string('mode', 10)->default('page'); /* system = whole computer (Chrome permission) | page = only our page */
                $table->timestamp('started_at')->nullable();
                $table->timestamp('ended_at')->nullable();
                $table->timestamp('last_beat_at')->nullable();
                $table->timestamps();
                $table->index(['user_id', 'work_date']);
                $table->index(['work_date', 'state']);
            });
        }
    }

    public function down(): void
    {
        /* kept on purpose: work history is never dropped by a rollback */
    }
};
