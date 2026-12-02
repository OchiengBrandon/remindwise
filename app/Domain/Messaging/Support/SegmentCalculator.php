<?php

declare(strict_types=1);

namespace App\Domain\Messaging\Support;

use App\Support\Facades\Settings;

/**
 * SMS encoding and part count (spec 06 §3): GSM-7 (extension characters count twice) or UCS-2.
 * Part sizes (single / multi-part, per encoding) come from the sms.segment_limits setting.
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
            if (str_contains(self::GSM_BASIC, $char)) {
                $length++;
            } elseif (str_contains(self::GSM_EXTENDED, $char)) {
                $length += 2;
            } else {
                $offending[$char] = $char;
            }
        }

        $encoding = $offending === [] ? 'GSM' : 'UCS2';
        if ($encoding === 'UCS2') {
            $length = count($chars);
        }
        /** @var array<string, array{single: int, multi: int}> $limits */
        $limits = Settings::get('sms.segment_limits')->array();
        ['single' => $single, 'multi' => $multi] = $limits[strtolower($encoding)];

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
