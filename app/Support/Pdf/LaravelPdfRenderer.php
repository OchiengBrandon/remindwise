<?php

declare(strict_types=1);

namespace App\Support\Pdf;

use Spatie\Browsershot\Browsershot;
use Spatie\LaravelPdf\PdfBuilder;

/**
 * spatie/laravel-pdf v2 supports both engines behind one builder: Browsershot (headless
 * Chrome, vps) and DomPDF (pure PHP, shared hosting). The driver is injected by the runtime mode.
 */
final readonly class LaravelPdfRenderer implements PdfRenderer
{
    public function __construct(
        private string $driver,
        private ?string $chromePath = null,
    ) {}

    public function render(string $html, array $options = []): string
    {
        $builder = (new PdfBuilder)->driver($this->driver)->html($html);

        if (isset($options['format'])) {
            $builder->format($options['format']);
        }

        if ($options['landscape'] ?? false) {
            $builder->landscape();
        }

        if (isset($options['margins'])) {
            $m = $options['margins'];
            $builder->margins($m['top'], $m['right'], $m['bottom'], $m['left']);
        }

        if ($this->driver === 'browsershot' && $this->chromePath !== null && $this->chromePath !== '') {
            $chromePath = $this->chromePath;
            $builder->withBrowsershot(static fn (Browsershot $browsershot): Browsershot => $browsershot
                ->setChromePath($chromePath)
                ->noSandbox());
        }

        return $builder->generatePdfContent();
    }

    public function driver(): string
    {
        return $this->driver;
    }
}
