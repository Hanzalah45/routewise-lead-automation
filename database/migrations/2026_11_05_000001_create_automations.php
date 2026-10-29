<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Automations: "when this happens, and these conditions hold, do these things inside Routewise". Every run is recorded, and a run is
 * unique per automation and event, so a repeated event never does the same work twice.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('automations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('workspace_id')->nullable()->index()->constrained('workspaces')->cascadeOnDelete();
            $table->string('name', 120);
            $table->boolean('enabled')->default(true);
            $table->string('trigger', 30);
            $table->json('conditions');
            $table->json('actions');
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('automation_runs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('workspace_id')->nullable()->index()->constrained('workspaces')->cascadeOnDelete();
            $table->foreignId('automation_id')->constrained('automations')->cascadeOnDelete();
            $table->string('event_key', 120);
            $table->string('subject', 60);                 // for example "lead 12", "deal 7"
            $table->string('status', 10);                  // ok, failed, skipped
            $table->text('message')->nullable();
            $table->timestamp('created_at')->useCurrent()->index();
            $table->unique(['automation_id', 'event_key']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('automation_runs');
        Schema::dropIfExists('automations');
    }
};
