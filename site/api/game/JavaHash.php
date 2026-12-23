<?php
declare(strict_types=1);

namespace Game;

/** Хеширование строк ровно так, как это делает Java. Работает без mbstring. */
final class JavaHash
{
    /** Коды символов UTF-16, как их отдаёт String.charAt(). */
    public static function chars(string $s): array
    {
        $units = [];
        foreach (preg_split('//u', $s, -1, PREG_SPLIT_NO_EMPTY) as $ch) {
            $b = array_values(unpack('C*', $ch));
            switch (count($b)) {
                case 1: $cp = $b[0]; break;
                case 2: $cp = ($b[0] & 0x1F) << 6 | ($b[1] & 0x3F); break;
                case 3: $cp = ($b[0] & 0x0F) << 12 | ($b[1] & 0x3F) << 6 | ($b[2] & 0x3F); break;
                default: $cp = ($b[0] & 0x07) << 18 | ($b[1] & 0x3F) << 12 | ($b[2] & 0x3F) << 6 | ($b[3] & 0x3F);
            }
            if ($cp > 0xFFFF) { // суррогатная пара
                $cp -= 0x10000;
                $units[] = 0xD800 | ($cp >> 10);
                $units[] = 0xDC00 | ($cp & 0x3FF);
            } else {
                $units[] = $cp;
            }
        }
        return $units;
    }

    /** Символ для показа; половинку суррогатной пары показываем как \uXXXX. */
    public static function show(int $unit): string
    {
        $escaped = sprintf('\u%04X', $unit);
        return $unit >= 0xD800 && $unit <= 0xDFFF ? $escaped : json_decode('"' . $escaped . '"');
    }

    /** String.hashCode() в виде беззнакового 32-битного числа. */
    public static function hashCode(string $s): int
    {
        $h = 0;
        foreach (self::chars($s) as $c) {
            $h = (31 * $h + $c) & 0xFFFFFFFF;
        }
        return $h;
    }

    /** HashMap.hash(): h ^ (h >>> 16). */
    public static function spread(int $h): int
    {
        return $h ^ ($h >> 16);
    }

    /** То же 32-битное число, но со знаком, как его напечатает Java. */
    public static function signed(int $h): int
    {
        return $h > 0x7FFFFFFF ? $h - 0x100000000 : $h;
    }
}
