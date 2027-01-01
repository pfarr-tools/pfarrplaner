<?php

use App\Services\OrganizationBackfillService;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Erstellt Schattenmodelle für Organisationen, Bezirke und zeitliche Zuständigkeiten.
     */
    public function up(): void
    {
        Schema::create('organizations', function (Blueprint $table): void {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->string('type', 32)->default('parish');
            $table->string('name');
            $table->string('legal_name')->nullable();
            $table->date('valid_from')->nullable();
            $table->date('valid_to')->nullable();
            $table->foreignId('successor_organization_id')->nullable()->constrained('organizations')->nullOnDelete();
            $table->foreignId('legacy_city_id')->nullable()->unique()->constrained('cities')->nullOnDelete();
            $table->timestamps();
            $table->index(['type', 'valid_from', 'valid_to']);
        });

        Schema::create('organization_relations', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('parent_organization_id')->constrained('organizations')->cascadeOnDelete();
            $table->foreignId('child_organization_id')->constrained('organizations')->cascadeOnDelete();
            $table->string('relation_type', 32)->default('member');
            $table->date('valid_from');
            $table->date('valid_to')->nullable();
            $table->timestamps();
            $table->unique(
                ['parent_organization_id', 'child_organization_id', 'relation_type', 'valid_from'],
                'organization_relations_unique'
            );
            $table->index(['child_organization_id', 'valid_from', 'valid_to'], 'organization_relations_child_idx');
        });

        Schema::create('districts', function (Blueprint $table): void {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->string('type', 32)->default('pastoral');
            $table->string('name');
            $table->date('valid_from')->nullable();
            $table->date('valid_to')->nullable();
            $table->foreignId('legacy_parish_id')->nullable()->unique()->constrained('parishes')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('district_organization', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('district_id')->constrained('districts')->cascadeOnDelete();
            $table->foreignId('organization_id')->constrained('organizations')->cascadeOnDelete();
            $table->string('role', 32)->default('owner');
            $table->date('valid_from');
            $table->date('valid_to')->nullable();
            $table->timestamps();
            $table->unique(['district_id', 'organization_id', 'role', 'valid_from'], 'district_organization_unique');
        });

        Schema::create('organization_user', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained('organizations')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('role', 32)->default('member');
            $table->date('valid_from');
            $table->date('valid_to')->nullable();
            $table->timestamps();
            $table->unique(['organization_id', 'user_id', 'role', 'valid_from'], 'organization_user_unique');
        });

        Schema::create('district_user', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('district_id')->constrained('districts')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('role', 32)->default('member');
            $table->date('valid_from');
            $table->date('valid_to')->nullable();
            $table->timestamps();
            $table->unique(['district_id', 'user_id', 'role', 'valid_from'], 'district_user_unique');
        });

        app(OrganizationBackfillService::class)->backfill();
    }

    /**
     * Entfernt die Organisations-Schattenmodelle.
     */
    public function down(): void
    {
        Schema::dropIfExists('district_user');
        Schema::dropIfExists('organization_user');
        Schema::dropIfExists('district_organization');
        Schema::dropIfExists('districts');
        Schema::dropIfExists('organization_relations');
        Schema::dropIfExists('organizations');
    }
};
