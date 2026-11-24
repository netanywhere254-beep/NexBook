<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class NexbookOrganizationTaxProfile extends Model
{
    protected $table = 'nexbook_organization_tax_profiles';

    protected $fillable = [
        'organization_id', 'jurisdiction_id', 'taxpayer_type', 'tax_regime',
        'taxpayer_identifier', 'filing_frequency', 'registration_effective_from', 'settings',
    ];

    protected $hidden = ['taxpayer_identifier'];

    protected function casts(): array
    {
        return ['registration_effective_from' => 'date', 'settings' => 'array', 'taxpayer_identifier' => 'encrypted'];
    }

    public function jurisdiction(): BelongsTo
    {
        return $this->belongsTo(NexbookTaxJurisdiction::class, 'jurisdiction_id');
    }
}
