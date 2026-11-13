<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Wording a team uses again and again. A saved reply only fills the normal email or WhatsApp form: a person reads it and presses Send.
        Schema::create('saved_replies', function (Blueprint $table) {
            $table->id();
            $table->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            $table->string('title', 60);
            $table->string('channel', 10)->default('any');   // any | email | whatsapp
            $table->string('subject', 150)->nullable();
            $table->text('body');
            $table->string('created_by', 100)->nullable();
            $table->timestamps();
            $table->unique(['workspace_id', 'title']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('saved_replies');
    }
};
