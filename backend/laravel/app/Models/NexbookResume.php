<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class NexbookResume extends Model
{
    use SoftDeletes;

    protected $table = 'nexbook_resumes';

    protected $fillable = ['organization_id', 'created_by', 'title', 'template_key', 'status', 'content', 'version'];

    protected function casts(): array
    {
        return ['content' => 'array'];
    }
}
