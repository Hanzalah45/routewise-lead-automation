<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The platform operator (super admin) flag, and API tokens. Only a hash of a token is stored. A token with a workspace acts for that workspace as
 * the person who made it; a token without one is a platform token and works only while that person is still a super admin.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', fn (Blueprint $t) => $t->boolean('is_platform_admin')->default(false)->index());

        Schema::create('api_tokens', function (Blueprint $t) {
            $t->id();
            $t->foreignId('workspace_id')->nullable()->constrained()->cascadeOnDelete();
            $t->foreignId('user_id')->constrained()->cascadeOnDelete();
            $t->string('name', 80);
            $t->string('prefix', 12);                  // shown in lists so a person can tell tokens apart
            $t->string('token_hash', 64)->unique();    // SHA-256 of the token; the token itself is shown once and never stored
            $t->boolean('can_write')->default(false);
            $t->timestamp('last_used_at')->nullable();
            $t->timestamp('expires_at')->nullable();
            $t->timestamp('revoked_at')->nullable();
            $t->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('api_tokens');
        Schema::table('users', fn (Blueprint $t) => $t->dropColumn('is_platform_admin'));
    }
};
