<?php

namespace App\\Models;

use Illuminate\\Database\\Eloquent\\Model;
use Illuminate\\Database\\Eloquent\\Relations\\BelongsTo;
use Illuminate\\Database\\Eloquent\\Relations\\HasMany;
use Illuminate\\Database\\Eloquent\\SoftDeletes;

class NexbookDocument extends Model
{
    use SoftDeletes;

    protected $table = 'nexbook_documents';

    protected $fillable = [
        'organization_id', 'created_by', 'updated_by', 'title',
        'content', 'format', 'tags', 'is_favorite', 'version',
    ];

    protected function casts(): array
    {
        return ['tags' => 'array', 'is_favorite' => 'boolean'];
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function revisions(): HasMany
    {
        return $this->hasMany(NexbookDocumentRevision::class, 'document_id')->latest('version');
    }
}
