<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Email messages to a lead share the messages table with WhatsApp; an email has a subject and a sender address to reply to. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('messages', function (Blueprint $table) {
            $table->string('subject', 190)->nullable()->after('channel');
            $table->string('reply_to', 190)->nullable()->after('subject');
        });
    }

    public function down(): void
    {
        Schema::table('messages', function (Blueprint $table) {
            $table->dropColumn(['subject', 'reply_to']);
        });
    }
};
