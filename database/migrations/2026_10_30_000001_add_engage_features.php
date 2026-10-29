<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('leads', function (Blueprint $table) {
            // AI (or rule-based) qualification of the message, kept apart from the rule score.
            $table->json('ai')->nullable()->after('score_breakdown');
            $table->string('ai_provider', 60)->nullable()->after('ai');
            $table->timestamp('qualified_at')->nullable()->after('ai_provider');
            $table->boolean('fast_track')->default(false)->after('qualified_at');

            // Speed to lead: first response clock and escalation.
            $table->timestamp('first_response_due_at')->nullable()->index()->after('synced_at');
            $table->timestamp('first_response_at')->nullable()->after('first_response_due_at');
            $table->string('first_response_by')->nullable()->after('first_response_at');
            $table->string('first_response_channel', 20)->nullable()->after('first_response_by');
            $table->string('sla_status', 12)->default('none')->index()->after('first_response_channel');   // none, pending, met, breached
            $table->unsignedTinyInteger('escalation_level')->default(0)->after('sla_status');
            $table->timestamp('escalated_at')->nullable()->after('escalation_level');
        });

        Schema::create('messages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('lead_id')->constrained()->cascadeOnDelete();
            $table->string('direction', 3);               // out, in
            $table->string('channel', 20)->default('whatsapp');
            $table->string('kind', 12);                   // auto, manual, inbound
            $table->text('body');
            $table->string('status', 12);                 // recorded (simulated), sent, delivered, read, failed, received
            $table->string('sender')->nullable();         // agent name, "Routewise assistant" or the lead
            $table->string('external_id')->nullable()->index();
            $table->string('error')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('messages');
        Schema::table('leads', function (Blueprint $table) {
            $table->dropColumn(['ai', 'ai_provider', 'qualified_at', 'fast_track', 'first_response_due_at', 'first_response_at', 'first_response_by', 'first_response_channel', 'sla_status', 'escalation_level', 'escalated_at']);
        });
    }
};
