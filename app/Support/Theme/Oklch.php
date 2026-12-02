<?php

declare(strict_types=1);

namespace App\Support\Theme;

use InvalidArgumentException;

/**
 * An OKLCH colour (Björn Ottosson's OKLab in polar form). Converts from/to sRGB hex so tenant
 * brand colours can be turned into perceptually even 50–950 scales (spec 18 §1).
 */
final readonly class Oklch
{
    public function __construct(
        public float $l,
        public float $c,
        public float $h,
    ) {}

    public static function fromHex(string $hex): self
    {
        $hex = ltrim(trim($hex), '#');

        if (strlen($hex) === 3) {
            $hex = $hex[0].$hex[0].$hex[1].$hex[1].$hex[2].$hex[2];
        }

        if (preg_match('/^[0-9a-fA-F]{6}$/', $hex) !== 1) {
            throw new InvalidArgumentException("Invalid hex colour [#{$hex}].");
        }

        [$r, $g, $b] = array_map(static fn (string $pair): float => self::toLinear(hexdec($pair) / 255), str_split($hex, 2));

        $l = 0.4122214708 * $r + 0.5363325363 * $g + 0.0514459929 * $b;
        $m = 0.2119034982 * $r + 0.6806995451 * $g + 0.1073969566 * $b;
        $s = 0.0883024619 * $r + 0.2817188376 * $g + 0.6299787005 * $b;

        $l_ = self::cbrt($l);
        $m_ = self::cbrt($m);
        $s_ = self::cbrt($s);

        $L = 0.2104542553 * $l_ + 0.7936177850 * $m_ - 0.0040720468 * $s_;
        $A = 1.9779984951 * $l_ - 2.4285922050 * $m_ + 0.4505937099 * $s_;
        $B = 0.0259040371 * $l_ + 0.7827717662 * $m_ - 0.8086757660 * $s_;

        $c = sqrt($A ** 2 + $B ** 2);
        $h = rad2deg(atan2($B, $A));

        return new self($L, $c, $h < 0 ? $h + 360 : $h);
    }

    /** @return array{0: float, 1: float, 2: float} linear-light sRGB (may fall outside 0..1 when out of gamut) */
    public function toLinearRgb(): array
    {
        $a = $this->c * cos(deg2rad($this->h));
        $b = $this->c * sin(deg2rad($this->h));

        $l_ = $this->l + 0.3963377774 * $a + 0.2158037573 * $b;
        $m_ = $this->l - 0.1055613458 * $a - 0.0638541728 * $b;
        $s_ = $this->l - 0.0894841775 * $a - 1.2914855480 * $b;

        $l = $l_ ** 3;
        $m = $m_ ** 3;
        $s = $s_ ** 3;

        return [
            4.0767416621 * $l - 3.3077115913 * $m + 0.2309699292 * $s,
            -1.2684380046 * $l + 2.6097574011 * $m - 0.3413193965 * $s,
            -0.0041960863 * $l - 0.7034186147 * $m + 1.7076147010 * $s,
        ];
    }

    public function inGamut(): bool
    {
        foreach ($this->toLinearRgb() as $channel) {
            if ($channel < -0.0001 || $channel > 1.0001) {
                return false;
            }
        }

        return true;
    }

    /** Reduce chroma until the colour fits sRGB (keeps hue and lightness). */
    public function clampToGamut(): self
    {
        if ($this->inGamut()) {
            return $this;
        }

        $low = 0.0;
        $high = $this->c;

        for ($i = 0; $i < 24; $i++) {
            $mid = ($low + $high) / 2;
            (new self($this->l, $mid, $this->h))->inGamut() ? $low = $mid : $high = $mid;
        }

        return new self($this->l, $low, $this->h);
    }

    public function toHex(): string
    {
        $rgb = array_map(static fn (float $v): int => (int) round(max(0.0, min(1.0, self::toGamma($v))) * 255), $this->clampToGamut()->toLinearRgb());

        return sprintf('#%02x%02x%02x', ...$rgb);
    }

    /** WCAG relative luminance. */
    public function luminance(): float
    {
        [$r, $g, $b] = array_map(static fn (float $v): float => max(0.0, min(1.0, $v)), $this->clampToGamut()->toLinearRgb());

        return 0.2126 * $r + 0.7152 * $g + 0.0722 * $b;
    }

    public function contrastWith(self $other): float
    {
        $a = $this->luminance();
        $b = $other->luminance();

        return (max($a, $b) + 0.05) / (min($a, $b) + 0.05);
    }

    public function withLightness(float $l): self
    {
        return new self(max(0.0, min(1.0, $l)), $this->c, $this->h);
    }

    public function withChroma(float $c): self
    {
        return new self($this->l, max(0.0, $c), $this->h);
    }

    public function css(): string
    {
        return sprintf('oklch(%.4f %.4f %.3f)', $this->l, $this->c, $this->h);
    }

    private static function toLinear(float $v): float
    {
        return $v <= 0.04045 ? $v / 12.92 : (($v + 0.055) / 1.055) ** 2.4;
    }

    private static function toGamma(float $v): float
    {
        return $v <= 0.0031308 ? 12.92 * $v : 1.055 * ($v ** (1 / 2.4)) - 0.055;
    }

    private static function cbrt(float $v): float
    {
        return $v < 0 ? -((-$v) ** (1 / 3)) : $v ** (1 / 3);
    }
}
