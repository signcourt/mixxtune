<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * W247 MIXXTUNE_WORK_STATION
 * work.mixxtune.com: YouTube channels, the staff of each channel by desk, and the work on one piece of content
 * (any YouTube video, not only a song) as a chain of steps (audio -> video -> poster -> upload -> claim -> claim release -> check).
 * No files are kept here - a step is only "done" or "pending + reason".
 * All tables are new. Nothing existing is touched.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('office_channels')) {
            Schema::create('office_channels', function (Blueprint $table) {
                $table->id();
                $table->string('name', 150);
                $table->string('url', 500);
                $table->string('category', 80)->nullable(); /* any kind of channel: music, kids, devotional ... */
                $table->boolean('is_active')->default(true);
                $table->unsignedBigInteger('created_by')->nullable();
                $table->timestamps();
            });
        }

        if (!Schema::hasTable('office_channel_staff')) {
            Schema::create('office_channel_staff', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('channel_id')->index();
                $table->unsignedBigInteger('user_id')->index();
                $table->string('desk', 20); /* audio | video | poster | uploader | operations | manager */
                $table->timestamps();
                $table->unique(['channel_id', 'user_id', 'desk']);
            });
        }

        if (!Schema::hasTable('office_jobs')) {
            Schema::create('office_jobs', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('channel_id')->index();
                $table->string('song_name', 200);
                $table->date('release_date')->nullable();
                $table->unsignedSmallInteger('claim_days')->default(30);
                $table->date('claim_release_on')->nullable();
                $table->string('youtube_url', 500)->nullable();
                $table->string('status', 20)->default('open'); /* open | done | cancelled */
                $table->unsignedBigInteger('created_by')->nullable();
                $table->timestamp('finished_at')->nullable();
                $table->timestamps();
                $table->index(['status', 'channel_id']);
            });
        }

        if (!Schema::hasTable('office_job_steps')) {
            Schema::create('office_job_steps', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('job_id')->index();
                $table->unsignedBigInteger('channel_id')->index();
                $table->unsignedTinyInteger('step'); /* 1..7 */
                $table->unsignedSmallInteger('round')->default(1); /* claim release may repeat */
                $table->string('desk', 20);
                $table->string('status', 20)->default('waiting'); /* waiting | open | pending | done | cancelled */
                $table->date('show_from')->nullable(); /* a dated step comes up on this day */
                $table->date('due_on')->nullable();
                $table->timestamp('opened_at')->nullable();
                $table->text('pending_reason')->nullable();
                $table->text('note')->nullable();
                $table->string('link', 500)->nullable();
                $table->unsignedBigInteger('acted_by')->nullable();
                $table->timestamp('done_at')->nullable();
                $table->date('reminded_on')->nullable();
                $table->unsignedTinyInteger('late_level')->default(0); /* 0 none, 1 manager told, 2 super admin told */
                $table->timestamps();
                $table->index(['status', 'desk', 'channel_id']);
            });
        }

        if (!Schema::hasTable('office_job_logs')) {
            Schema::create('office_job_logs', function (Blueprint $table) {
                $table->id();
                $table->unsignedBigInteger('job_id')->index();
                $table->unsignedBigInteger('step_id')->nullable();
                $table->string('action', 30);
                $table->text('note')->nullable();
                $table->unsignedBigInteger('user_id')->nullable();
                $table->timestamp('created_at')->nullable();
            });
        }
    }

    public function down(): void
    {
        /* kept on purpose: the work history is never dropped by a rollback */
    }
};
