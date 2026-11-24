<?php

namespace App\\Models;

use Illuminate\\Database\\Eloquent\\Model;
use Illuminate\\Database\\Eloquent\\Relations\\BelongsTo;

class NexbookDocumentRevision extends Model
{
    protected $table = 'nexbook_document_revisions';

    protected $fillable = ['document_id', 'edited_by', 'version', 'title', 'content', 'format'];

    public function document(): BelongsTo
    {
        return $this->belongsTo(NexbookDocument::class, 'document_id');
    }
}
