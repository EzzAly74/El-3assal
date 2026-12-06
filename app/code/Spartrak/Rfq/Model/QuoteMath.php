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

    public function couponAmount(float $grandTotal, float $percent): float
    {
        return round($grandTotal * min(100.0, max(0.0, $percent)) / 100, 2);
    }
}
