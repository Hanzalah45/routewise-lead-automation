<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Calls reported by a phone provider (Zoom Phone), one row per provider call id. A call is attached to a lead only when exactly one lead has
 * the other party's number; otherwise it waits in a review queue (match_state none or ambiguous) and is never attached silently.
 * provider_events remembers every webhook delivery already processed, so a repeated delivery changes nothing.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('call_records', function (Blueprint $table) {
            $table->id();
            $table->foreignId('workspace_id')->nullable()->index()->constrained('workspaces')->cascadeOnDelete();
            $table->string('uuid', 36)->unique();
            $table->foreignId('lead_id')->nullable()->constrained('leads')->nullOnDelete();
            $table->string('provider', 12)->default('zoom');
            $table->string('provider_call_id', 120);
            $table->string('direction', 10)->default('unknown');       // inbound, outbound, unknown
            $table->string('from_number', 40)->nullable();
            $table->string('to_number', 40)->nullable();
            $table->string('agent_extension', 20)->nullable();
            $table->string('status', 10)->default('ringing');          // ringing, connected, ended, missed, rejected, voicemail
            $table->string('result', 60)->nullable();                  // the provider's own wording
            $table->timestamp('started_at')->nullable();
            $table->timestamp('answered_at')->nullable();
            $table->timestamp('ended_at')->nullable();
            $table->unsignedInteger('talk_seconds')->nullable();
            $table->boolean('has_recording')->default(false);
            $table->string('recording_ref', 120)->nullable();
            $table->string('match_state', 10)->default('none');        // matched, ambiguous, none, manual
            $table->timestamp('logged_at')->nullable();                // when the lead timeline was written
            $table->string('review_status', 10)->default('unreviewed');
            $table->unsignedBigInteger('reviewed_by')->nullable();
            $table->timestamp('reviewed_at')->nullable();
            $table->string('review_note', 500)->nullable();
            $table->timestamps();
            $table->unique(['workspace_id', 'provider', 'provider_call_id']);
            $table->index(['workspace_id', 'match_state']);
            $table->index(['lead_id', 'started_at']);
        });

        Schema::create('provider_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('workspace_id')->nullable()->index()->constrained('workspaces')->cascadeOnDelete();
            $table->string('provider', 12);
            $table->string('event_key', 64);
            $table->timestamp('created_at')->useCurrent();
            $table->unique(['workspace_id', 'provider', 'event_key']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('provider_events');
        Schema::dropIfExists('call_records');
    }
};
