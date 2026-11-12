<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Lead capture: a source can also take a public website form, and a lead remembers which ad, page and campaign it came from. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('lead_sources', function (Blueprint $table) {
            $table->boolean('form_enabled')->default(false)->after('active');
            $table->text('allowed_origins')->nullable()->after('form_enabled');   // websites allowed to post the form, one per line; empty = any
            $table->string('thanks_message', 200)->nullable()->after('allowed_origins');
            $table->string('meta_page_id', 40)->nullable()->after('thanks_message')->index();   // the Facebook Page whose lead forms feed this source
            $table->text('meta_token')->nullable()->after('meta_page_id');                      // encrypted Page access token
            $table->timestamp('last_failed_at')->nullable()->after('last_used_at');
        });

        Schema::table('leads', function (Blueprint $table) {
            $table->json('attribution')->nullable()->after('raw_payload');   // utm_*, gclid, fbclid, page, referrer, campaign
        });
    }

    public function down(): void
    {
        Schema::table('leads', fn (Blueprint $table) => $table->dropColumn('attribution'));
        Schema::table('lead_sources', fn (Blueprint $table) => $table->dropColumn(['form_enabled', 'allowed_origins', 'thanks_message', 'meta_page_id', 'meta_token', 'last_failed_at']));
    }
};
