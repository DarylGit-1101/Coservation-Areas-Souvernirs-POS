<?php

namespace App\Services;

use App\Enums\DiscountType;
use App\Enums\TaxMode;
use InvalidArgumentException;

final class PricingCalculator
{
    public const BPS_DENOMINATOR = 10000;

    /**
     * Exact integer Half-Up division for non-negative numerators and positive denominators.
     * Avoids float precision drift and PHP/JS tie-breaking differences.
     */
    public static function roundHalfUpDiv(int $numerator, int $denominator): int
    {
        if ($denominator <= 0) {
            throw new InvalidArgumentException('Denominator must be greater than zero.');
        }

        if ($numerator < 0) {
            throw new InvalidArgumentException('Numerator must be non-negative.');
        }

        return intdiv(2 * $numerator + $denominator, 2 * $denominator);
    }

    /**
     * Calculate deterministic integer-cent totals for a POS cart/receipt.
     *
     * @param array{
     *   tax_mode: string|TaxMode,
     *   default_tax_rate_bps: int,
     *   items: array<int, array{
     *     unit_price_cents: int,
     *     quantity: int,
     *     discount_type?: string|DiscountType|null,
     *     discount_value?: int,
     *     tax_rate_bps?: int|null
     *   }>,
     *   cart_discount_type?: string|DiscountType|null,
     *   cart_discount_value?: int,
     *   donation_cents?: int,
     *   payments?: array<int, array{
     *     method: string,
     *     amount_cents: int,
     *     tendered_cents?: int|null
     *   }>
     * } $input
     * @return array{
     *   subtotal_cents: int,
     *   discount_total_cents: int,
     *   tax_total_cents: int,
     *   donation_cents: int,
     *   grand_total_cents: int,
     *   paid_total_cents: int,
     *   change_cents: int,
     *   lines: array<int, array{
     *     subtotal_cents: int,
     *     discount_cents: int,
     *     tax_cents: int,
     *     line_total_cents: int
     *   }>
     * }
     */
    public function calculate(array $input): array
    {
        $taxMode = $input['tax_mode'] instanceof TaxMode
            ? $input['tax_mode']
            : TaxMode::from($input['tax_mode']);

        $defaultTaxRateBps = (int) ($input['default_tax_rate_bps'] ?? 0);
        if ($defaultTaxRateBps < 0) {
            throw new InvalidArgumentException('Default tax rate bps must be non-negative.');
        }

        $donationCents = (int) ($input['donation_cents'] ?? 0);
        if ($donationCents < 0) {
            throw new InvalidArgumentException('Donation cents must be non-negative.');
        }

        $items = $input['items'] ?? [];
        $workingLines = [];
        $subtotalCents = 0;
        $totalNetBeforeCart = 0;

        foreach ($items as $item) {
            $unitPrice = (int) $item['unit_price_cents'];
            $quantity = (int) $item['quantity'];

            if ($unitPrice < 0 || $quantity <= 0) {
                throw new InvalidArgumentException('Line unit price must be non-negative and quantity must be positive.');
            }

            $lineSubtotal = $unitPrice * $quantity;
            $lineDiscount = $this->computeDiscount(
                $lineSubtotal,
                $item['discount_type'] ?? null,
                (int) ($item['discount_value'] ?? 0),
            );
            $netBeforeCart = $lineSubtotal - $lineDiscount;

            $taxRateBps = array_key_exists('tax_rate_bps', $item) && $item['tax_rate_bps'] !== null
                ? (int) $item['tax_rate_bps']
                : $defaultTaxRateBps;

            if ($taxRateBps < 0) {
                throw new InvalidArgumentException('Tax rate bps must be non-negative.');
            }

            $workingLines[] = [
                'subtotal_cents' => $lineSubtotal,
                'item_discount_cents' => $lineDiscount,
                'net_before_cart_cents' => $netBeforeCart,
                'tax_rate_bps' => $taxRateBps,
            ];

            $subtotalCents += $lineSubtotal;
            $totalNetBeforeCart += $netBeforeCart;
        }

        $cartDiscountCents = $this->computeDiscount(
            $totalNetBeforeCart,
            $input['cart_discount_type'] ?? null,
            (int) ($input['cart_discount_value'] ?? 0),
        );

        $cartAllocations = $this->allocateCartDiscount($workingLines, $totalNetBeforeCart, $cartDiscountCents);

        $lines = [];
        $discountTotalCents = 0;
        $taxTotalCents = 0;
        $linesGrandTotalCents = 0;

        foreach ($workingLines as $index => $line) {
            $totalLineDiscount = $line['item_discount_cents'] + $cartAllocations[$index];
            $taxableCents = $line['subtotal_cents'] - $totalLineDiscount;
            $taxRateBps = $line['tax_rate_bps'];

            if ($taxRateBps === 0 || $taxableCents === 0) {
                $taxCents = 0;
            } elseif ($taxMode === TaxMode::Inclusive) {
                $taxCents = self::roundHalfUpDiv($taxableCents * $taxRateBps, self::BPS_DENOMINATOR + $taxRateBps);
            } else {
                $taxCents = self::roundHalfUpDiv($taxableCents * $taxRateBps, self::BPS_DENOMINATOR);
            }

            $lineTotalCents = $taxMode === TaxMode::Inclusive
                ? $taxableCents
                : $taxableCents + $taxCents;

            $lines[] = [
                'subtotal_cents' => $line['subtotal_cents'],
                'discount_cents' => $totalLineDiscount,
                'tax_cents' => $taxCents,
                'line_total_cents' => $lineTotalCents,
            ];

            $discountTotalCents += $totalLineDiscount;
            $taxTotalCents += $taxCents;
            $linesGrandTotalCents += $lineTotalCents;
        }

        $grandTotalCents = $linesGrandTotalCents + $donationCents;

        $paidTotalCents = 0;
        $changeCents = 0;

        foreach ($input['payments'] ?? [] as $payment) {
            $amount = (int) $payment['amount_cents'];
            if ($amount < 0) {
                throw new InvalidArgumentException('Payment amount must be non-negative.');
            }

            $tendered = array_key_exists('tendered_cents', $payment) && $payment['tendered_cents'] !== null
                ? (int) $payment['tendered_cents']
                : $amount;

            if ($tendered < 0) {
                throw new InvalidArgumentException('Payment tendered amount must be non-negative.');
            }

            $paidTotalCents += $amount;
            if ($tendered > $amount) {
                $changeCents += $tendered - $amount;
            }
        }

        return [
            'subtotal_cents' => $subtotalCents,
            'discount_total_cents' => $discountTotalCents,
            'tax_total_cents' => $taxTotalCents,
            'donation_cents' => $donationCents,
            'grand_total_cents' => $grandTotalCents,
            'paid_total_cents' => $paidTotalCents,
            'change_cents' => $changeCents,
            'lines' => $lines,
        ];
    }

    private function computeDiscount(int $baseCents, string|DiscountType|null $type, int $value): int
    {
        if ($type === null || $baseCents <= 0 || $value <= 0) {
            return 0;
        }

        $discountType = $type instanceof DiscountType ? $type : DiscountType::from($type);

        $discount = match ($discountType) {
            DiscountType::Fixed => $value,
            DiscountType::Percent => self::roundHalfUpDiv($baseCents * $value, self::BPS_DENOMINATOR),
        };

        return min($discount, $baseCents);
    }

    /**
     * Proportionally allocate cart discount across positive-net lines with exact remainder on the last eligible line.
     *
     * @param  array<int, array{net_before_cart_cents: int}>  $workingLines
     * @return array<int, int>
     */
    private function allocateCartDiscount(array $workingLines, int $totalNetBeforeCart, int $cartDiscountCents): array
    {
        $allocations = array_fill(0, count($workingLines), 0);

        if ($cartDiscountCents <= 0 || $totalNetBeforeCart <= 0) {
            return $allocations;
        }

        $lastEligibleIndex = null;
        foreach ($workingLines as $index => $line) {
            if ($line['net_before_cart_cents'] > 0) {
                $lastEligibleIndex = $index;
            }
        }

        if ($lastEligibleIndex === null) {
            return $allocations;
        }

        $remaining = $cartDiscountCents;

        foreach ($workingLines as $index => $line) {
            $lineNet = $line['net_before_cart_cents'];
            if ($lineNet <= 0) {
                continue;
            }

            if ($index === $lastEligibleIndex) {
                $allocations[$index] = min($remaining, $lineNet);
                $remaining -= $allocations[$index];
            } else {
                $share = self::roundHalfUpDiv($cartDiscountCents * $lineNet, $totalNetBeforeCart);
                $share = min($share, $lineNet, $remaining);
                $allocations[$index] = $share;
                $remaining -= $share;
            }
        }

        return $allocations;
    }
}
