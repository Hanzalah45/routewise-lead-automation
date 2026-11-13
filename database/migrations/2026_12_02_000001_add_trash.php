<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // A deleted contact, company or deal is copied here, with the notes and tasks that went with it, and kept for 30 days so a mistake can be undone.
        // The record itself is deleted exactly as before, so no list, count or report ever shows it; restoring puts the same rows back.
        Schema::create('trash_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $table->string('kind', 10);                       // contact | company | deal
            $table->unsignedBigInteger('record_id');          // the id the record had
            $table->string('title', 200);
            $table->string('detail', 200)->nullable();
            $table->unsignedBigInteger('created_by')->nullable();   // who created the record (decides who may restore it, like deleting)
            $table->unsignedBigInteger('owner_id')->nullable();
            $table->string('deleted_by', 100)->nullable();
            $table->longText('payload');                      // the rows, as JSON
            $table->timestamp('deleted_at')->useCurrent();
            $table->timestamp('expires_at');
            $table->index(['workspace_id', 'deleted_at']);
            $table->index('expires_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('trash_items');
    }
};
