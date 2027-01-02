<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Ordnet Access-Tokens derselben OAuth-Token-Familie wie ihre Refresh-Tokens zu.
     */
    public function up(): void
    {
        Schema::table('oauth_access_tokens', function (Blueprint $table): void {
            $table->string('family_id', 64)->nullable()->after('oauth_client_id')->index();
        });
    }

    /**
     * Entfernt die Familienzuordnung wieder.
     */
    public function down(): void
    {
        Schema::table('oauth_access_tokens', function (Blueprint $table): void {
            $table->dropIndex(['family_id']);
        });
        Schema::table('oauth_access_tokens', function (Blueprint $table): void {
            $table->dropColumn('family_id');
        });
    }
};
