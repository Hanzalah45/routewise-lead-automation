<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Manual leads and a manual Hot/Warm/Cold label.
 *
 * "tier" stays what the scoring rules calculated. "temperature" is what a person decided, kept in its own column with who,
 * when and why, so a re-score can never overwrite it and a report can show both.
 * A workspace's manual leads belong to one hidden source of kind "manual" (it has no webhook: it is inactive).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('lead_sources', function (Blueprint $table) {
            $table->string('kind', 12)->default('webhook')->after('slug');   // webhook | manual
        });

        Schema::table('leads', function (Blueprint $table) {
            $table->string('temperature', 8)->nullable()->after('tier');          // hot | warm | cold; null = not set by a person
            $table->unsignedBigInteger('temperature_set_by')->nullable()->after('temperature');
            $table->timestamp('temperature_set_at')->nullable()->after('temperature_set_by');
            $table->string('temperature_reason', 200)->nullable()->after('temperature_set_at');
            $table->unsignedBigInteger('created_by')->nullable()->after('workspace_id');   // the person who typed a manual lead in
        });
    }

    public function down(): void
    {
        Schema::table('leads', function (Blueprint $table) {
            $table->dropColumn(['temperature', 'temperature_set_by', 'temperature_set_at', 'temperature_reason', 'created_by']);
        });
        Schema::table('lead_sources', function (Blueprint $table) {
            $table->dropColumn('kind');
        });
    }
};
