<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Each person's own say over the courtesy emails: quiet hours and three switches. Deadline alerts are never touched by these.
        Schema::create('alert_preferences', function (Blueprint $table) {
            $table->id();
            $table->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('quiet_from', 5)->nullable();   // "22:00", in the workspace's time zone
            $table->string('quiet_to', 5)->nullable();     // "07:00"
            $table->boolean('email_arrived')->default(true);
            $table->boolean('email_mentions')->default(true);
            $table->boolean('email_nudges')->default(true);
            $table->timestamps();
            $table->unique(['workspace_id', 'user_id']);
        });

        // What kind of notification a row is, so a person's settings can be applied. Empty means "urgent": never delayed, never muted.
        Schema::table('outbox_messages', function (Blueprint $table) {
            $table->string('kind', 20)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('outbox_messages', function (Blueprint $table) {
            $table->dropColumn('kind');
        });
        Schema::dropIfExists('alert_preferences');
    }
};
