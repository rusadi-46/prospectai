<?php

namespace App\Domain\Sales\Services;

class ProposalPricingService
{
    public function calculate(array $items, float $discountAmount = 0, float $taxRate = 0): array
    {
        $subtotal = 0.0;
        foreach ($items as $item) {
            $subtotal += max(0, (float) $item['quantity']) * max(0, (float) $item['unit_price']);
        }

        $discount = min(max(0, $discountAmount), $subtotal);
        $taxable = max(0, $subtotal - $discount);
        $tax = round($taxable * max(0, $taxRate) / 100, 2);

        return [
            'subtotal' => round($subtotal, 2),
            'discount_amount' => round($discount, 2),
            'tax_rate' => round(max(0, $taxRate), 3),
            'tax_amount' => $tax,
            'total_amount' => round($taxable + $tax, 2),
        ];
    }
}
