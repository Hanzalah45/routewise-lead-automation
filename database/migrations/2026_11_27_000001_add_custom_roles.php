<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // A custom role is a named preset that sits on one of the built-in roles (viewer, member or manager, never admin or owner).
        // The membership keeps the built-in role in `role`, so everything that already checks ranks keeps working; the custom role only
        // switches a few named permissions and the records a person may read.
        Schema::create('custom_roles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $table->string('name', 40);
            $table->string('base_role', 10);
            $table->boolean('can_export')->default(false);
            $table->boolean('can_review')->default(false);
            $table->boolean('can_delete')->default(false);
            $table->boolean('can_reassign')->default(false);
            $table->string('scope', 5)->default('own');   // own | team | all
            $table->timestamps();
            $table->unique(['workspace_id', 'name']);
        });

        Schema::table('workspace_user', function (Blueprint $table) {
            $table->unsignedBigInteger('custom_role_id')->nullable()->after('role');
            $table->index('custom_role_id');
        });
    }

    public function down(): void
    {
        Schema::table('workspace_user', function (Blueprint $table) {
            $table->dropIndex(['custom_role_id']);
            $table->dropColumn('custom_role_id');
        });
        Schema::dropIfExists('custom_roles');
    }
};
