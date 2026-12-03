<?php

declare(strict_types=1);

namespace App\Domain\Email\Support;

/** Turns plain text into simple, safe HTML (escaped paragraphs and line breaks) and HTML back into text. */
final class EmailBody
{
    public static function htmlFromText(string $text, ?string $signatureHtml = null): string
    {
        $paragraphs = preg_split("/\n\s*\n/", str_replace("\r\n", "\n", trim($text))) ?: [];
        $html = implode('', array_map(
            static fn (string $p): string => '<p style="margin:0 0 16px">'.nl2br(e($p), false).'</p>',
            array_filter($paragraphs, static fn (string $p): bool => trim($p) !== ''),
        ));
        if ($signatureHtml !== null && trim($signatureHtml) !== '') {
            $html .= '<div style="margin-top:24px;color:#555">'.self::clean($signatureHtml).'</div>';
        }

        return '<!DOCTYPE html><html><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"></head>'
            .'<body style="margin:0;padding:24px;font-family:Arial,Helvetica,sans-serif;font-size:15px;line-height:1.5;color:#111">'.$html.'</body></html>';
    }

    public static function textFromHtml(string $html): string
    {
        $html = preg_replace(['/<(br|\/p|\/div|\/h[1-6]|\/li|\/tr)\b[^>]*>/i', '/<li\b[^>]*>/i'], ["\n", '- '], $html) ?? $html;
        $text = html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8');

        return trim((string) preg_replace("/\n{3,}/", "\n\n", (string) preg_replace('/[ \t]+/', ' ', $text)));
    }

    /** Keeps only basic formatting tags in staff-written HTML (signatures); drops scripts, styles and attributes except links. */
    public static function clean(string $html): string
    {
        $html = (string) preg_replace('#<(script|style|iframe|object)\b[^>]*>.*?</\1>#is', '', $html);
        $html = strip_tags($html, '<p><br><b><strong><i><em><u><a><span><div><ul><ol><li>');

        return (string) preg_replace_callback('/<(\w+)([^>]*)>/', static function (array $m): string {
            if (mb_strtolower($m[1]) === 'a' && preg_match('/href\s*=\s*"(https?:\/\/[^"]+|mailto:[^"]+)"/i', $m[2], $href) === 1) {
                return '<a href="'.e($href[1]).'">';
            }

            return '<'.$m[1].'>';
        }, $html);
    }
}
