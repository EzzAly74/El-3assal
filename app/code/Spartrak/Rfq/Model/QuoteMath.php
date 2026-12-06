<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\Rfq\Model;

/**
 * The quotation's arithmetic, in one place (Figma B3 / D4·a):
 *
 *   net price     = original × (1 − discount %), to 2 decimals
 *   line total    = net × qty
 *   «المجموع قبل الخصم»  Σ original × qty     (available lines only)
 *   «خصم عرض السعر»      Σ (original − net) × qty
 *   «الإجمالي»           Σ line total
 *   «كوبون الخصم (5%)»   5% of «الإجمالي» — after the quote discount
 *
 * Figma's own numbers: 24,180.00 − 2,228.00 = 21,952.00; 5% → 1,097.60;
 * 20,854.40. A line marked «مش متوفرة» has no price and counts for nothing.
 */
class QuoteMath
{
    /**
     * @param array{qty: float, original_price: float|null, discount_percent: float|null, is_available: bool} $line
     * @return array{unit_price: float|null, row_total: float|null}
     */
    public function line(array $line): array
    {
        if (!$line['is_available'] || $line['original_price'] === null) {
            return ['unit_price' => null, 'row_total' => null];
        }

        $percent = min(100.0, max(0.0, (float) $line['discount_percent']));
        $unit = round($line['original_price'] * (1 - $percent / 100), 2);

        return ['unit_price' => $unit, 'row_total' => round($unit * $line['qty'], 2)];
    }

    /**
     * @param array<int, array{qty: float, original_price: float|null, unit_price: float|null, is_available: bool}> $lines
     * @return array{subtotal_original: float, discount_amount: float, grand_total: float}
     */
    public function totals(array $lines): array
    {
        $subtotal = 0.0;
        $grand = 0.0;

        foreach ($lines as $line) {
            if (!$line['is_available'] || $line['unit_price'] === null || $line['original_price'] === null) {
                continue;
            }

            $subtotal += $line['original_price'] * $line['qty'];
            $grand += round($line['unit_price'] * $line['qty'], 2);
        }

        $subtotal = round($subtotal, 2);
        $grand = round($grand, 2);

        return [
            'subtotal_original' => $subtotal,
            'discount_amount' => round($subtotal - $grand, 2),
            'grand_total' => $grand,
        ];
    }

    /**
     * The discount percentage that makes line() charge exactly `$net` per
     * unit on `$original` — the inverse of line(), for a quotation line priced
     * from the customer's own price list (Model\Admin\SheetImport).
     *
     * A line stores an original price and a percentage, and line() rounds the
     * net to two decimals. A percentage rounded naively to the column's four
     * decimals can land the net one piastre off (list 1,234.50, net 987.65).
     * So the closest four-decimal percentage is tried first and then nudged a
     * ten-thousandth at a time until line() reproduces the net exactly.
     *
     * Exact whenever one ten-thousandth of a percent of the original is at most
     * a piastre, i.e. for any original up to 10,000 per unit. Above that the
     * closest reachable net is returned and `exact` says so, so the caller can
     * tell the sales team rather than quote a different figure silently.
     *
     * @return array{percent: float, exact: bool}
     */
    public function discountFor(float $original, float $net): array
    {
        $target = round($net, 2);

        if ($original <= 0.0 || $target >= round($original, 2)) {
            return ['percent' => 0.0, 'exact' => $target === round($original, 2) || $original <= 0.0];
        }

        $unit = static fn (float $percent): float => round($original * (1 - $percent / 100), 2);
        $start = round((1 - $target / $original) * 100, 4);
        $best = $start;
        $bestGap = abs($unit($start) - $target);

        // 200 steps either way covers ±0.02% — far beyond the rounding error
        // of the starting guess, which is at most half a step.
        for ($step = 1; $step <= 200 && $bestGap >= 0.005; $step++) {
            foreach ([$start + $step / 10000, $start - $step / 10000] as $candidate) {
                $candidate = round($candidate, 4);

                if ($candidate < 0.0 || $candidate >= 100.0) {
                    continue;
                }

                $gap = abs($unit($candidate) - $target);

                if ($gap < $bestGap - 1e-9) {
                    $best = $candidate;
                    $bestGap = $gap;
                }
            }
        }

        return ['percent' => $best, 'exact' => $bestGap < 0.005];
    }

    public function couponAmount(float $grandTotal, float $percent): float
    {
        return round($grandTotal * min(100.0, max(0.0, $percent)) / 100, 2);
    }
}
