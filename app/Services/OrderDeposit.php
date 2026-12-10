<?php

namespace App\Services;

use App\Models\CartItem;

class OrderDeposit
{
    public const PERCENT = 30;
    public const BULK_QUANTITY = 20;

    public static function requiredFor(iterable $items): bool
    {
        $quantity = 0;
        foreach ($items as $item) {
            if (! $item->product->requiresStock() || $item->customization || $item->customization_reference_path) {
                return true;
            }
            $quantity += $item->quantity;
        }

        return $quantity >= self::BULK_QUANTITY;
    }

    public static function amount(int $totalInHalalas): int
    {
        return intdiv($totalInHalalas * self::PERCENT + 99, 100);
    }

    public static function lineTotal(CartItem $item): int
    {
        return self::halalas($item->product->price) * $item->quantity;
    }

    public static function halalas(string $amount): int
    {
        [$riyals, $halalas] = array_pad(explode('.', $amount, 2), 2, '0');

        return ((int) $riyals * 100) + (int) str_pad(substr($halalas, 0, 2), 2, '0');
    }

    public static function format(int $amount): string
    {
        return sprintf('%d.%02d', intdiv($amount, 100), $amount % 100);
    }
}
