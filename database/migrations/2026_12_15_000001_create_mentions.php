<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // The in-app list of "somebody told you about a lead". The email is still sent; this is the same message waiting inside the product, unread until opened.
        Schema::create('mentions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();    // who was told
            $table->foreignId('lead_id')->constrained()->cascadeOnDelete();
            $table->string('by_name', 100);
            $table->string('excerpt', 300);
            $table->timestamp('read_at')->nullable();
            $table->timestamp('created_at')->useCurrent();
            $table->index(['user_id', 'read_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('mentions');
    }
};
