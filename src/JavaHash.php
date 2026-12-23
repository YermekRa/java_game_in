<?php

declare(strict_types=1);

namespace Game;

/** Хеширование строк ровно так, как это делает Java. */
final class JavaHash
{
    /** @return list<int> коды символов UTF-16, как их отдаёт String.charAt() */
    public static function chars(string $s): array
    {
        return $s === '' ? [] : array_values(unpack('n*', mb_convert_encoding($s, 'UTF-16BE', 'UTF-8')));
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
