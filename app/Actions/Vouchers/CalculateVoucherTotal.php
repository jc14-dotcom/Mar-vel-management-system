<?php

namespace App\Actions\Vouchers;

use Illuminate\Validation\ValidationException;

class CalculateVoucherTotal
{
    /**
     * @param  array<int, array{amount?: ?string, line_type: 'expense'|'deduction'|'heading'}>  $items
     */
    public function handle(array $items): string
    {
        $totalCents = 0;

        foreach ($items as $item) {
            if ($item['line_type'] === 'heading') {
                continue;
            }

            if (! in_array($item['line_type'], ['expense', 'deduction'], true)) {
                throw ValidationException::withMessages([
                    'items' => 'Each line must be an expense, deduction, or heading.',
                ]);
            }

            $amount = $item['amount'] ?? null;

            if ($amount === null) {
                throw ValidationException::withMessages([
                    'items' => 'Each expense or deduction row must have a valid amount.',
                ]);
            }

            [$whole, $fraction] = array_pad(explode('.', $amount, 2), 2, '');
            $amountCents = ((int) $whole * 100) + (int) str_pad($fraction, 2, '0');

            $totalCents += $item['line_type'] === 'deduction'
                ? -$amountCents
                : $amountCents;
        }

        if (abs($totalCents) > 999_999_999_999) {
            throw ValidationException::withMessages([
                'items' => 'The calculated voucher total exceeds the supported amount.',
            ]);
        }

        $absoluteCents = abs($totalCents);
        $sign = $totalCents < 0 ? '-' : '';

        return $sign.intdiv($absoluteCents, 100).'.'.str_pad((string) ($absoluteCents % 100), 2, '0', STR_PAD_LEFT);
    }
}
