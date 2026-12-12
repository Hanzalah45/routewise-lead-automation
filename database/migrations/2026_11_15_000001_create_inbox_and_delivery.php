<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Inbound messages no lead could be matched to (a person reviews them; nothing is attached silently), and honest delivery state for the
 * outbox. Outbox rows that existed before delivery was built are marked "skipped" so switching delivery on never sends an old backlog.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('unmatched_messages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('workspace_id')->nullable()->index()->constrained('workspaces')->cascadeOnDelete();
            $table->string('uuid', 36)->unique();
            $table->string('channel', 12);                         // email, whatsapp
            $table->string('from_address', 190);
            $table->string('subject', 190)->nullable();
            $table->text('body');
            $table->string('external_id', 190)->nullable();
            $table->string('state', 10)->default('open');          // open, attached, dismissed
            $table->string('match_state', 10)->default('none');    // none, ambiguous
            $table->foreignId('lead_id')->nullable()->constrained('leads')->nullOnDelete();
            $table->unsignedBigInteger('resolved_by')->nullable();
            $table->timestamp('resolved_at')->nullable();
            $table->timestamp('received_at')->useCurrent();
            $table->timestamps();
            $table->unique(['workspace_id', 'channel', 'external_id']);
            $table->index(['workspace_id', 'state']);
        });

        Schema::table('outbox_messages', function (Blueprint $table) {
            $table->string('status', 10)->default('pending');      // pending, sent, failed, skipped
            $table->unsignedTinyInteger('attempts')->default(0);
            $table->timestamp('sent_at')->nullable();
            $table->string('error', 300)->nullable();
        });
        DB::table('outbox_messages')->update(['status' => 'skipped', 'error' => 'Recorded before delivery existed. Never sent.']);
    }

    public function down(): void
    {
        Schema::table('outbox_messages', function (Blueprint $table) {
            $table->dropColumn(['status', 'attempts', 'sent_at', 'error']);
        });
        Schema::dropIfExists('unmatched_messages');
    }
};
