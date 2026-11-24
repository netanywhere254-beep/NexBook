<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('nexbook_tax_jurisdictions', function (Blueprint $table): void {
            $table->id();
            $table->char('country_code', 2);
            $table->string('subdivision_code', 20)->default('');
            $table->string('name', 140);
            $table->char('currency', 3);
            $table->string('timezone', 64)->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->unique(['country_code', 'subdivision_code']);
        });

        Schema::create('nexbook_tax_rules', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('jurisdiction_id')->constrained('nexbook_tax_jurisdictions')->restrictOnDelete();
            $table->string('tax_code', 40);
            $table->string('name', 140);
            $table->unsignedInteger('rate_basis_points');
            $table->boolean('is_inclusive')->default(false);
            $table->boolean('is_compound')->default(false);
            $table->date('effective_from');
            $table->date('effective_to')->nullable();
            $table->unsignedInteger('rule_version')->default(1);
            $table->string('legal_reference', 255)->nullable();
            $table->text('source_url')->nullable();
            $table->string('status', 20)->default('draft');
            $table->timestamps();
            $table->index(['jurisdiction_id', 'tax_code', 'status', 'effective_from'], 'tax_rule_lookup_idx');
            $table->unique(['jurisdiction_id', 'tax_code', 'rule_version']);
        });

        Schema::create('nexbook_organization_tax_profiles', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->unique()->constrained()->cascadeOnDelete();
            $table->foreignId('jurisdiction_id')->constrained('nexbook_tax_jurisdictions')->restrictOnDelete();
            $table->string('taxpayer_type', 40)->default('business');
            $table->string('tax_regime', 80)->nullable();
            $table->string('taxpayer_identifier', 100)->nullable();
            $table->string('filing_frequency', 30)->nullable();
            $table->date('registration_effective_from')->nullable();
            $table->json('settings')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('nexbook_organization_tax_profiles');
        Schema::dropIfExists('nexbook_tax_rules');
        Schema::dropIfExists('nexbook_tax_jurisdictions');
    }
};
