<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * A provider that redelivers the same message at the same moment (WhatsApp retries) must not store it twice. The handler already checks first;
 * this is the database-level stop for two deliveries that both pass the check. A message without a provider id (a simulated one) is not affected.
 * If a database somehow already holds duplicates, the extra copies (never the first) are removed so the rule can exist.
 */
return new class extends Migration
{
    public function up(): void
    {
        $dupes = DB::table('messages')->whereNotNull('external_id')
            ->groupBy('workspace_id', 'channel', 'external_id')->havingRaw('count(*) > 1')
            ->selectRaw('workspace_id, channel, external_id, min(id) as keep_id')->get();
        foreach ($dupes as $d) {
            DB::table('messages')->where('workspace_id', $d->workspace_id)->where('channel', $d->channel)
                ->where('external_id', $d->external_id)->where('id', '!=', $d->keep_id)->delete();
        }

        Schema::table('messages', function (Blueprint $table) {
            $table->unique(['workspace_id', 'channel', 'external_id'], 'messages_workspace_channel_external_unique');
        });
    }

    public function down(): void
    {
        Schema::table('messages', function (Blueprint $table) {
            $table->dropUnique('messages_workspace_channel_external_unique');
        });
    }
};
