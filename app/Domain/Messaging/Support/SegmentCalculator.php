<?php

declare(strict_types=1);

namespace App\Domain\Messaging\Support;

/**
 * SMS encoding and part count (spec 06 §3): GSM-7 (extension characters count twice) or UCS-2.
 * Part sizes are the standard 160/153 and 70/67 limits.
 */
final class SegmentCalculator
{
    private const string GSM_BASIC = "@£\$¥èéùìòÇ\nØø\rÅåΔ_ΦΓΛΩΠΨΣΘΞÆæßÉ !\"#¤%&'()*+,-./0123456789:;<=>?¡ABCDEFGHIJKLMNOPQRSTUVWXYZÄÖÑÜ§¿abcdefghijklmnopqrstuvwxyzäöñüà";

    private const string GSM_EXTENDED = "^{}\\[~]|€\f";

    /** @return array{encoding: 'GSM'|'UCS2', length: int, segments: int, per_segment: int, remaining: int, offending: list<string>} */
    public static function analyse(string $text): array
    {
        $chars = mb_str_split($text);
        $offending = [];
        $length = 0;

        foreach ($chars as $char) {
            if (mb_strpos(self::GSM_BASIC, $char) !== false) {
                $length++;
            } elseif (mb_strpos(self::GSM_EXTENDED, $char) !== false) {
                $length += 2;
            } else {
                $offending[$char] = $char;
            }
        }

        if ($offending !== []) {
            $length = count($chars);
            [$single, $multi] = [70, 67];
            $encoding = 'UCS2';
        } else {
            [$single, $multi] = [160, 153];
            $encoding = 'GSM';
        }

        $segments = $length <= $single ? 1 : (int) ceil($length / $multi);
        $perSegment = $segments === 1 ? $single : $multi;

        return [
            'encoding' => $encoding,
            'length' => $length,
            'segments' => max(1, $segments),
            'per_segment' => $perSegment,
            'remaining' => $perSegment * max(1, $segments) - $length,
            'offending' => array_values($offending),
        ];
    }
}
