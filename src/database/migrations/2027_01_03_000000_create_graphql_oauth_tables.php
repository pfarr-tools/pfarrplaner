<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Erstellt die Tabellen für OAuth-2.0-Clients, Tokens und signierte Dateidownloads.
     */
    public function up(): void
    {
        Schema::create('oauth_clients', function (Blueprint $table): void {
            $table->id();
            $table->string('client_id', 64)->unique();
            $table->string('name');
            $table->string('secret_hash', 64)->nullable();
            $table->string('token_endpoint_auth_method', 32)->default('none');
            $table->json('grant_types');
            $table->json('redirect_uris')->nullable();
            $table->json('scopes');
            $table->foreignId('organization_id')->nullable()->constrained('organizations')->nullOnDelete();
            $table->foreignId('created_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->boolean('active')->default(true);
            $table->timestamp('secret_rotated_at')->nullable();
            $table->timestamp('revoked_at')->nullable();
            $table->timestamps();
            $table->index(['organization_id', 'active']);
            $table->index(['created_by_user_id', 'active']);
        });

        Schema::create('oauth_authorization_codes', function (Blueprint $table): void {
            $table->id();
            $table->string('code_hash', 64)->unique();
            $table->foreignId('oauth_client_id')->constrained('oauth_clients')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->text('redirect_uri');
            $table->json('scopes');
            $table->string('code_challenge', 128);
            $table->string('code_challenge_method', 16)->default('S256');
            $table->timestamp('expires_at');
            $table->timestamp('used_at')->nullable();
            $table->timestamp('revoked_at')->nullable();
            $table->timestamps();
            $table->index(['oauth_client_id', 'expires_at']);
        });

        Schema::create('oauth_access_tokens', function (Blueprint $table): void {
            $table->id();
            $table->string('token_hash', 64)->unique();
            $table->foreignId('oauth_client_id')->constrained('oauth_clients')->cascadeOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->cascadeOnDelete();
            $table->foreignId('organization_id')->nullable()->constrained('organizations')->nullOnDelete();
            $table->json('scopes');
            $table->timestamp('expires_at');
            $table->timestamp('revoked_at')->nullable();
            $table->timestamps();
            $table->index(['oauth_client_id', 'expires_at']);
            $table->index(['user_id', 'expires_at']);
        });

        Schema::create('oauth_refresh_tokens', function (Blueprint $table): void {
            $table->id();
            $table->string('token_hash', 64)->unique();
            $table->string('family_id', 64);
            $table->foreignId('oauth_client_id')->constrained('oauth_clients')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->json('scopes');
            $table->timestamp('expires_at');
            $table->timestamp('used_at')->nullable();
            $table->timestamp('revoked_at')->nullable();
            $table->timestamps();
            $table->index(['oauth_client_id', 'family_id']);
            $table->index(['user_id', 'expires_at']);
        });

        Schema::create('graphql_document_download_grants', function (Blueprint $table): void {
            $table->id();
            $table->string('token_hash', 64)->unique();
            $table->foreignId('document_artifact_id')->constrained('document_artifacts')->cascadeOnDelete();
            $table->string('auth_context_hash', 64);
            $table->string('auth_token_type', 32);
            $table->unsignedBigInteger('auth_token_id')->nullable();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('oauth_client_id')->nullable()->constrained('oauth_clients')->nullOnDelete();
            $table->foreignId('organization_id')->nullable()->constrained('organizations')->nullOnDelete();
            $table->timestamp('expires_at');
            $table->timestamp('revoked_at')->nullable();
            $table->timestamp('redeemed_at')->nullable();
            $table->timestamps();
            $table->index(['document_artifact_id', 'expires_at'], 'graphql_download_grants_artifact_expires_index');
            $table->index(['user_id', 'expires_at'], 'graphql_download_grants_user_expires_index');
        });
    }

    /**
     * Entfernt die OAuth- und Downloadtabellen in umgekehrter Reihenfolge.
     */
    public function down(): void
    {
        Schema::dropIfExists('graphql_document_download_grants');
        Schema::dropIfExists('oauth_refresh_tokens');
        Schema::dropIfExists('oauth_access_tokens');
        Schema::dropIfExists('oauth_authorization_codes');
        Schema::dropIfExists('oauth_clients');
    }
};
