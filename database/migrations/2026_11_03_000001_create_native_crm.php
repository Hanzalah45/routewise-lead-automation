<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * HizFlow's own CRM: companies, contacts, pipelines with stages, deals and activities. Every table is per workspace
 * (workspace_id, enforced by the BelongsToWorkspace model scope). workspace_id is nullable only because SQLite cannot add a
 * NOT NULL column later; the model layer refuses to save a row without one.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('companies', function (Blueprint $table) {
            $table->id();
            $table->foreignId('workspace_id')->nullable()->index()->constrained('workspaces')->cascadeOnDelete();
            $table->string('uuid', 36)->unique();
            $table->string('name', 160);
            $table->string('domain', 190)->nullable();
            $table->string('industry', 80)->nullable();
            $table->string('country', 2)->nullable();
            $table->foreignId('owner_id')->nullable()->constrained('owners')->nullOnDelete();
            $table->text('notes')->nullable();
            $table->timestamps();
            $table->index(['workspace_id', 'name']);
            $table->unique(['workspace_id', 'domain']);
        });

        Schema::create('contacts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('workspace_id')->nullable()->index()->constrained('workspaces')->cascadeOnDelete();
            $table->string('uuid', 36)->unique();
            $table->foreignId('company_id')->nullable()->constrained('companies')->nullOnDelete();
            $table->string('first_name', 80)->nullable();
            $table->string('last_name', 80)->nullable();
            $table->string('email', 190)->nullable();
            $table->string('phone', 40)->nullable();
            $table->string('job_title', 120)->nullable();
            $table->string('country', 2)->nullable();
            $table->foreignId('owner_id')->nullable()->constrained('owners')->nullOnDelete();
            $table->string('source', 80)->nullable();               // where it came from: a lead source slug, "import", "manual"
            $table->json('properties')->nullable();                  // lead score and tier when it came from HizFlow intake
            $table->timestamps();
            $table->unique(['workspace_id', 'email']);
            $table->index(['workspace_id', 'last_name']);
        });

        Schema::create('pipelines', function (Blueprint $table) {
            $table->id();
            $table->foreignId('workspace_id')->nullable()->index()->constrained('workspaces')->cascadeOnDelete();
            $table->string('name', 80);
            $table->boolean('is_default')->default(false);
            $table->timestamps();
        });

        Schema::create('pipeline_stages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('workspace_id')->nullable()->index()->constrained('workspaces')->cascadeOnDelete();
            $table->foreignId('pipeline_id')->constrained('pipelines')->cascadeOnDelete();
            $table->string('name', 60);
            $table->unsignedSmallInteger('position');
            $table->unsignedTinyInteger('probability')->default(0);   // 0 to 100, for weighted pipeline value
            $table->string('kind', 8)->default('open');                // open, won, lost
            $table->timestamps();
        });

        Schema::create('deals', function (Blueprint $table) {
            $table->id();
            $table->foreignId('workspace_id')->nullable()->index()->constrained('workspaces')->cascadeOnDelete();
            $table->string('uuid', 36)->unique();
            $table->foreignId('pipeline_id')->constrained('pipelines')->cascadeOnDelete();
            $table->foreignId('stage_id')->constrained('pipeline_stages');
            $table->foreignId('contact_id')->nullable()->constrained('contacts')->nullOnDelete();
            $table->foreignId('company_id')->nullable()->constrained('companies')->nullOnDelete();
            $table->foreignId('owner_id')->nullable()->constrained('owners')->nullOnDelete();
            $table->string('name', 160);
            $table->unsignedBigInteger('amount_cents')->nullable();
            $table->string('currency', 3)->default('USD');
            $table->date('expected_close_on')->nullable();
            $table->string('status', 8)->default('open')->index();    // open, won, lost; follows the stage
            $table->timestamp('closed_at')->nullable();
            $table->string('lost_reason', 190)->nullable();
            $table->string('idempotency_key', 120)->nullable();       // a repeated intake call returns the same deal
            $table->timestamps();
            $table->unique(['workspace_id', 'idempotency_key']);
            $table->index(['workspace_id', 'stage_id']);
        });

        Schema::create('activities', function (Blueprint $table) {
            $table->id();
            $table->foreignId('workspace_id')->nullable()->index()->constrained('workspaces')->cascadeOnDelete();
            $table->foreignId('contact_id')->nullable()->constrained('contacts')->cascadeOnDelete();
            $table->foreignId('deal_id')->nullable()->constrained('deals')->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('kind', 10);                                // note, call, email, meeting, task
            $table->text('body');
            $table->timestamp('due_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();
            $table->index(['workspace_id', 'kind', 'completed_at']);
        });
    }

    public function down(): void
    {
        foreach (['activities', 'deals', 'pipeline_stages', 'pipelines', 'contacts', 'companies'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
