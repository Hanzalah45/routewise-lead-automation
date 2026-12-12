<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * One row per uploaded lead file. The file itself is kept (storage/app/lead-imports) until the import is finished, so a large
 * import can run in the background and be resumed. Nothing is written to the leads table until a person confirms the preview.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('lead_imports', function (Blueprint $table) {
            $table->id();
            $table->foreignId('workspace_id')->nullable()->index()->constrained('workspaces')->cascadeOnDelete();
            $table->string('uuid', 36)->unique();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->string('filename', 190);
            $table->string('path', 255);
            $table->string('status', 12)->default('uploaded');   // uploaded, mapped, queued, running, done, failed
            $table->json('headers');
            $table->unsignedInteger('total_rows')->default(0);
            $table->json('mapping')->nullable();                  // target field => file column
            $table->json('options')->nullable();                  // duplicates policy, owner, temperature
            $table->json('analysis')->nullable();                 // the preview counts and the first problems
            $table->unsignedInteger('processed_rows')->default(0);
            $table->unsignedInteger('created_count')->default(0);
            $table->unsignedInteger('updated_count')->default(0);
            $table->unsignedInteger('skipped_count')->default(0);
            $table->unsignedInteger('failed_count')->default(0);
            $table->string('errors_path', 255)->nullable();
            $table->string('fatal', 255)->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('finished_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('lead_imports');
    }
};
