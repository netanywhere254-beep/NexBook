<?php

namespace App\Services;

use App\Models\NexbookOrganizationTaxProfile;
use App\Models\NexbookTaxRule;
use Illuminate\Validation\ValidationException;

class NexbookTaxCalculator
{
    /**
     * Amounts are accepted as decimal strings and converted to integer minor units.
     * This avoids binary floating-point arithmetic in tax calculations.
     */
    public function calculate(int $organizationId, array $lines, string $date): array
    {
        $profile = NexbookOrganizationTaxProfile::query()
            ->with('jurisdiction')
            ->where('organization_id', $organizationId)
            ->first();

        if (!$profile || !$profile->jurisdiction || !$profile->jurisdiction->is_active) {
            throw ValidationException::withMessages([
                'tax_profile' => 'Configure an active tax jurisdiction for this organisation first.',
            ]);
        }

        $results = [];
        $taxTotalMinor = 0;

        foreach ($lines as $index => $line) {
            $amountMinor = $this->toMinorUnits((string) $line['amount']);
            $taxCode = strtoupper($line['tax_code'] ?? 'STANDARD');

            $rule = NexbookTaxRule::query()
                ->where('jurisdiction_id', $profile->jurisdiction_id)
                ->where('tax_code', $taxCode)
                ->whereIn('status', ['published', 'retired'])
                ->whereDate('effective_from', '<=', $date)
                ->where(function ($query) use ($date): void {
                    $query->whereNull('effective_to')->orWhereDate('effective_to', '>=', $date);
                })
                ->orderByDesc('rule_version')
                ->first();

            if (!$rule) {
                throw ValidationException::withMessages([
                    "lines.{$index}.tax_code" => "No published tax rule for {$taxCode} on {$date} in the organisation's configured jurisdiction.",
                ]);
            }

            if ($rule->is_compound) {
                throw ValidationException::withMessages([
                    "lines.{$index}.tax_code" => 'This tax rule is compound and is not supported by the current calculator. It must not be estimated as a simple tax.',
                ]);
            }

            $rate = (int) $rule->rate_basis_points;
            if ($rate < 0 || $rate > 10000) {
                throw ValidationException::withMessages([
                    "lines.{$index}.tax_code" => 'The configured tax rate is outside the supported safe calculation range.',
                ]);
            }

            $taxMinor = $rule->is_inclusive
                ? $this->roundRatio($amountMinor * $rate, 10000 + $rate)
                : $this->roundRatio($amountMinor * $rate, 10000);

            $lineNet = $rule->is_inclusive ? $amountMinor - $taxMinor : $amountMinor;
            $lineGross = $rule->is_inclusive ? $amountMinor : $amountMinor + $taxMinor;
            $taxTotalMinor += $taxMinor;

            $results[] = [
                'description' => $line['description'] ?? null,
                'tax_code' => $rule->tax_code,
                'tax_name' => $rule->name,
                'tax_rate_basis_points' => $rate,
                'rule_id' => $rule->id,
                'rule_version' => $rule->rule_version,
                'legal_reference' => $rule->legal_reference,
                'source_url' => $rule->source_url,
                'inclusive' => $rule->is_inclusive,
                'net' => $this->fromMinorUnits($lineNet),
                'tax' => $this->fromMinorUnits($taxMinor),
                'gross' => $this->fromMinorUnits($lineGross),
            ];
        }

        $subtotalMinor = array_sum(array_map(
            fn (array $line): int => $this->toMinorUnits($line['net']),
            $results
        ));
        $grossMinor = array_sum(array_map(
            fn (array $line): int => $this->toMinorUnits($line['gross']),
            $results
        ));

        return [
            'jurisdiction' => [
                'country_code' => $profile->jurisdiction->country_code,
                'subdivision_code' => $profile->jurisdiction->subdivision_code,
                'name' => $profile->jurisdiction->name,
                'currency' => $profile->jurisdiction->currency,
                'tax_regime' => $profile->tax_regime,
            ],
            'calculation_date' => $date,
            'subtotal' => $this->fromMinorUnits($subtotalMinor),
            'tax_total' => $this->fromMinorUnits($taxTotalMinor),
            'total' => $this->fromMinorUnits($grossMinor),
            'lines' => $results,
            'disclaimer' => 'Indicative calculation from the configured published rule set. Confirm registration, exemptions, thresholds, filing treatment and current law with the relevant tax authority or a qualified tax professional.',
        ];
    }

    private function toMinorUnits(string $amount): int
    {
        if (!preg_match('/^\d{1,12}(?:\.\d{1,2})?$/', $amount)) {
            throw ValidationException::withMessages(['amount' => 'Amounts must be non-negative decimal values with up to two decimal places.']);
        }

        [$whole, $fraction] = array_pad(explode('.', $amount, 2), 2, '0');
        return ((int) $whole * 100) + (int) str_pad($fraction, 2, '0');
    }

    private function fromMinorUnits(int $amount): string
    {
        return intdiv($amount, 100) . '.' . str_pad((string) ($amount % 100), 2, '0', STR_PAD_LEFT);
    }

    private function roundRatio(int $numerator, int $denominator): int
    {
        return intdiv($numerator + intdiv($denominator, 2), $denominator);
    }
}
