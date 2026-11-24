<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class NexbookInvoiceLine extends Model
{
    protected $table = 'nexbook_invoice_lines';

    protected $fillable = [
        'invoice_id', 'revenue_account_id', 'description',
        'quantity', 'unit_price', 'line_total', 'gross_total', 'tax_code',
        'tax_rule_id', 'tax_rule_version', 'tax_rate_basis_points', 'tax_amount',
        'tax_inclusive', 'tax_legal_reference', 'tax_source_url',
    ];

    protected function casts(): array
    {
        return [
            'quantity' => 'decimal:3',
            'unit_price' => 'decimal:2',
            'line_total' => 'decimal:2',
            'gross_total' => 'decimal:2',
            'tax_amount' => 'decimal:2',
            'tax_inclusive' => 'boolean',
            'tax_rule_id' => 'integer',
            'tax_rule_version' => 'integer',
            'tax_rate_basis_points' => 'integer',
        ];
    }

    public function invoice(): BelongsTo
    {
        return $this->belongsTo(NexbookInvoice::class, 'invoice_id');
    }

    public function revenueAccount(): BelongsTo
    {
        return $this->belongsTo(NexispAccount::class, 'revenue_account_id');
    }
}
