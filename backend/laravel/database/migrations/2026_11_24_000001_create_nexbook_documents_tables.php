<?php

use Illuminate\\Database\\Migrations\\Migration;
use Illuminate\\Database\\Schema\\Blueprint;
use Illuminate\\Support\\Facades\\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('nexbook_documents', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('organization_id')->constrained()->cascadeOnDelete();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('title', 180);
            $table->longText('content')->nullable();
            $table->string('format', 20)->default('markdown');
            $table->json('tags')->nullable();
            $table->boolean('is_favorite')->default(false);
            $table->unsignedInteger('version')->default(1);
            $table->timestamps();
            $table->softDeletes();
            $table->index(['organization_id', 'updated_at']);
            $table->index(['organization_id', 'is_favorite']);
        });

        Schema::create('nexbook_document_revisions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('document_id')->constrained('nexbook_documents')->cascadeOnDelete();
            $table->foreignId('edited_by')->nullable()->constrained('users')->nullOnDelete();
            $table->unsignedInteger('version');
            $table->string('title', 180);
            $table->longText('content')->nullable();
            $table->string('format', 20);
            $table->timestamps();
            $table->unique(['document_id', 'version']);
            $table->index(['document_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('nexbook_document_revisions');
        Schema::dropIfExists('nexbook_documents');
    }
};
