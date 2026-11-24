<?php

namespace App\\Models;

use Illuminate\\Database\\Eloquent\\Model;
use Illuminate\\Database\\Eloquent\\SoftDeletes;

class NexbookFile extends Model
{
    use SoftDeletes;

    protected $table = 'nexbook_files';

    protected $fillable = [
        'organization_id', 'uploaded_by', 'original_name', 'storage_path',
        'mime_type', 'extension', 'size_bytes', 'sha256', 'processing_status', 'metadata',
    ];

    protected function casts(): array
    {
        return ['size_bytes' => 'integer', 'metadata' => 'array'];
    }
}
