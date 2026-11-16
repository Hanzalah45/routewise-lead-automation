<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('workspaces', function (Blueprint $table) {
            $table->timestamp('ended_at')->nullable()->index();      // when the workspace became read-only (trial or paid period over)
            $table->timestamp('deletion_warned_at')->nullable();      // when the owners were told the data will be deleted
        });

        // What was deleted and when. Holds no personal data: only the workspace's public id, its plan and counts.
        Schema::create('workspace_deletions', function (Blueprint $table) {
            $table->id();
            $table->string('workspace_uuid', 64)->index();
            $table->string('plan', 40)->nullable();
            $table->timestamp('ended_at')->nullable();
            $table->timestamp('deleted_at');
            $table->unsignedInteger('rows_deleted')->default(0);
            $table->unsignedInteger('people_deleted')->default(0);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('workspace_deletions');
        Schema::table('workspaces', function (Blueprint $table) {
            $table->dropColumn(['ended_at', 'deletion_warned_at']);
        });
    }
};
