<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * What a person or a tool adds to a call after the phone system reported it: the outcome a person recorded, the transcript Zoom produced, the
 * flags a plain text check found in it, an AI summary kept as a labelled draft, and scorecards with coaching notes from managers.
 * Nothing here changes whether a call counts as first contact; that stays a person's decision.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('call_records', function (Blueprint $table) {
            $table->string('outcome', 20)->nullable();
            $table->string('outcome_note', 500)->nullable();
            $table->unsignedBigInteger('outcome_by')->nullable();
            $table->timestamp('outcome_at')->nullable();
            $table->longText('transcript')->nullable();
            $table->string('transcript_state', 12)->default('none');   // none, fetched, unavailable, failed
            $table->timestamp('transcript_at')->nullable();
            $table->json('flags')->nullable();
            $table->text('summary')->nullable();
            $table->string('summary_label', 60)->nullable();
            $table->timestamp('summary_at')->nullable();
            $table->boolean('callback_scheduled')->default(false);
        });

        Schema::create('call_scores', function (Blueprint $table) {
            $table->id();
            $table->foreignId('workspace_id')->nullable()->index()->constrained('workspaces')->cascadeOnDelete();
            $table->string('uuid', 36)->unique();
            $table->foreignId('call_record_id')->constrained('call_records')->cascadeOnDelete();
            $table->unsignedBigInteger('scorer_id');
            $table->unsignedBigInteger('coachee_owner_id')->nullable()->index();   // the owner of the lead when the call was scored
            $table->json('ratings');                                              // [{key, label, weight, rating 1-5}]
            $table->unsignedTinyInteger('percent');
            $table->string('note', 500)->nullable();
            $table->string('coaching_note', 1000)->nullable();
            $table->timestamp('coaching_seen_at')->nullable();
            $table->timestamps();
            $table->unique(['call_record_id', 'scorer_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('call_scores');
        Schema::table('call_records', function (Blueprint $table) {
            $table->dropColumn(['outcome', 'outcome_note', 'outcome_by', 'outcome_at', 'transcript', 'transcript_state', 'transcript_at', 'flags', 'summary', 'summary_label', 'summary_at', 'callback_scheduled']);
        });
    }
};
