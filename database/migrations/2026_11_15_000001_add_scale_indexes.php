<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Indexes for the list screens at 100,000+ rows. Every list is scoped to one workspace and sorted by one column, so each index starts
 * with workspace_id and ends with the sort column (plus id as the tie-breaker where the list orders by it).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('leads', function (Blueprint $t) {
            $t->index(['workspace_id', 'first_response_at', 'first_response_due_at', 'id'], 'leads_ws_waiting_idx');   // Today: waiting, most overdue first
            $t->index(['workspace_id', 'received_at', 'id'], 'leads_ws_received_idx');                                  // Leads list, newest first
            $t->index(['workspace_id', 'owner_id', 'received_at'], 'leads_ws_owner_received_idx');                      // "my leads" and the owner filter
            $t->index(['workspace_id', 'lead_source_id', 'received_at'], 'leads_ws_source_received_idx');               // the source filter
        });
        Schema::table('lead_events', fn (Blueprint $t) => $t->index(['lead_id', 'id'], 'lead_events_lead_id_idx'));       // a lead's activity, newest first
        Schema::table('messages', function (Blueprint $t) {
            $t->index(['lead_id', 'id'], 'messages_lead_id_idx');                                                       // a conversation thread
            $t->index(['workspace_id', 'direction', 'created_at'], 'messages_ws_dir_created_idx');                      // Inbox: who wrote last
        });
        Schema::table('deals', fn (Blueprint $t) => $t->index(['workspace_id', 'stage_id', 'updated_at'], 'deals_ws_stage_updated_idx'));  // a pipeline column
        Schema::table('call_records', fn (Blueprint $t) => $t->index(['workspace_id', 'started_at'], 'calls_ws_started_idx'));             // Calls list
    }

    public function down(): void
    {
        Schema::table('leads', function (Blueprint $t) {
            $t->dropIndex('leads_ws_waiting_idx');
            $t->dropIndex('leads_ws_received_idx');
            $t->dropIndex('leads_ws_owner_received_idx');
            $t->dropIndex('leads_ws_source_received_idx');
        });
        Schema::table('lead_events', fn (Blueprint $t) => $t->dropIndex('lead_events_lead_id_idx'));
        Schema::table('messages', function (Blueprint $t) {
            $t->dropIndex('messages_lead_id_idx');
            $t->dropIndex('messages_ws_dir_created_idx');
        });
        Schema::table('deals', fn (Blueprint $t) => $t->dropIndex('deals_ws_stage_updated_idx'));
        Schema::table('call_records', fn (Blueprint $t) => $t->dropIndex('calls_ws_started_idx'));
    }
};
