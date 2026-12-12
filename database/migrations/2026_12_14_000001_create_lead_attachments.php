<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Files kept on a lead (a quote, a photo of the job, a signed form). The file itself sits on the server's private disk, never in a public folder.
        Schema::create('lead_attachments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $table->foreignId('lead_id')->constrained()->cascadeOnDelete();
            $table->string('uuid', 36)->unique();
            $table->string('name', 150);                // what the person called it, cleaned
            $table->string('path');                     // attachments/{workspace}/{lead}/{uuid}.{ext}
            $table->string('mime', 100);
            $table->unsignedInteger('size');             // bytes
            $table->string('uploaded_by', 100)->nullable();
            $table->timestamp('created_at')->useCurrent();
            $table->index(['lead_id', 'id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('lead_attachments');
    }
};
