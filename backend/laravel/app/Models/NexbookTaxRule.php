<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

class NexbookTaxRule extends Model
{
    protected $table = 'nexbook_tax_rules';

    protected $fillable = [
        'jurisdiction_id', 'tax_code', 'name', 'rate_basis_points', 'is_inclusive',
        'is_compound', 'effective_from', 'effective_to', 'rule_version',
        'legal_reference', 'source_url', 'status',
    ];

    protected static function booted(): void
    {
        static::updating(function (NexbookTaxRule $rule): void {
            if (!in_array($rule->getOriginal('status'), ['published', 'retired'], true)) {
                return;
            }

            $changed = array_diff(array_keys($rule->getDirty()), ['status', 'updated_at']);
            if ($rule->getOriginal('status') === 'published' && $rule->isDirty('status') && $rule->status === 'retired') {
                $hasSuccessor = static::query()
                    ->where('jurisdiction_id', $rule->jurisdiction_id)
                    ->where('tax_code', $rule->tax_code)
                    ->where('rule_version', '>', $rule->rule_version)
                    ->where('status', 'published')
                    ->exists();
                if (!$hasSuccessor) {
                    throw new LogicException('Publish a newer effective-dated version before retiring this rule.');
                }
            }

            if ($changed !== [] || ($rule->isDirty('status') && !($rule->getOriginal('status') === 'published' && $rule->status === 'retired'))) {
                throw new LogicException('Published tax rules are immutable. Create a new version instead.');
            }
        });

        static::deleting(function (NexbookTaxRule $rule): void {
            if (in_array($rule->status, ['published', 'retired'], true)) {
                throw new LogicException('Published tax rules cannot be deleted. Retire the version instead.');
            }
        });
    }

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
