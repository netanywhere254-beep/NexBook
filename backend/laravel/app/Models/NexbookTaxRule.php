<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class NexbookTaxRule extends Model
{
    protected $table = 'nexbook_tax_rules';

    protected $fillable = [
        'jurisdiction_id', 'tax_code', 'name', 'rate_basis_points', 'is_inclusive',
        'is_compound', 'effective_from', 'effective_to', 'rule_version',
        'legal_reference', 'source_url', 'status',
    ];

    protected function casts(): array
    {
        return [
            'rate_basis_points' => 'integer',
            'is_inclusive' => 'boolean',
            'is_compound' => 'boolean',
            'effective_from' => 'date',
            'effective_to' => 'date',
        ];
    }

    public function jurisdiction(): BelongsTo
    {
        return $this->belongsTo(NexbookTaxJurisdiction::class, 'jurisdiction_id');
    }
}
