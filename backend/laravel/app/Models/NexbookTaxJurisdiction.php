<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class NexbookTaxJurisdiction extends Model
{
    protected $table = 'nexbook_tax_jurisdictions';

    protected $fillable = ['country_code', 'subdivision_code', 'name', 'currency', 'timezone', 'is_active'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    public function rules(): HasMany
    {
        return $this->hasMany(NexbookTaxRule::class, 'jurisdiction_id');
    }
}
