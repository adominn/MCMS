<?php

declare(strict_types=1);

namespace App\Modules\Curriculum;

/**
 * Table 4 SLT & Credit computation helpers (D-81).
 * Credit = INT(SLT / 40), or INT(SLT / 80) for Industrial Training / Clinical Placement / Practicum.
 * SLT < 40 yields 0 credits (non-credit).
 */
final class SltCalculator
{
    public const SLT_PER_CREDIT_STANDARD = 40;

    public const SLT_PER_CREDIT_PRACTICAL = 80;

    public const ODL_MIN_PERCENT = 80.0;

    public static function computeCredit(int $slt, bool $isHalfEffective = false): int
    {
        if ($slt < self::SLT_PER_CREDIT_STANDARD) {
            return 0;
        }
        $divisor = $isHalfEffective ? self::SLT_PER_CREDIT_PRACTICAL : self::SLT_PER_CREDIT_STANDARD;

        return intdiv($slt, $divisor);
    }

    public static function computeOdlSharePercent(int $f2fPhysical, int $f2fOnline, int $nf2f): float
    {
        $total = $f2fPhysical + $f2fOnline + $nf2f;
        if ($total <= 0) {
            return 100.0; // Default when breakdown not yet entered
        }

        return round((($f2fOnline + $nf2f) / $total) * 100, 2);
    }
}
