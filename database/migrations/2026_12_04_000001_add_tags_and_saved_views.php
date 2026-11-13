<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Tags: a few plain words a team puts on leads ("VIP", "Quote sent") and filters by. The slug is the lower-case name, so "VIP" and "vip" are one tag.
        Schema::create('tags', function (Blueprint $table) {
            $table->id();
            $table->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $table->string('name', 30);
            $table->string('slug', 120);
            $table->timestamp('created_at')->useCurrent();
            $table->unique(['workspace_id', 'slug']);
        });

        Schema::create('lead_tag', function (Blueprint $table) {
            $table->foreignId('lead_id')->constrained()->cascadeOnDelete();
            $table->foreignId('tag_id')->constrained()->cascadeOnDelete();
            $table->primary(['lead_id', 'tag_id']);
            $table->index('tag_id');
        });

        // Saved views: a named set of filters on the Leads list, shared by the workspace.
        Schema::create('saved_views', function (Blueprint $table) {
            $table->id();
            $table->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $table->string('name', 40);
            $table->text('params');                       // JSON: only the filter keys the Leads list knows
            $table->string('created_by', 100)->nullable();
            $table->timestamps();
            $table->unique(['workspace_id', 'name']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('saved_views');
        Schema::dropIfExists('lead_tag');
        Schema::dropIfExists('tags');
    }
};
