<?php

declare(strict_types=1);

namespace App\Providers;

use App\Support\Pdf\LaravelPdfRenderer;
use App\Support\Pdf\PdfRenderer;
use App\Support\Runtime\RuntimeMode;
use Illuminate\Support\ServiceProvider;

/**
 * The only place that knows about the runtime mode (vps | shared). Queue/cache/broadcast
 * defaults are resolved in config/*.php from REMINDWISE_RUNTIME_MODE; everything bound here
 * hides the difference from feature code.
 */
class RuntimeServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(RuntimeMode::class, static fn (): RuntimeMode => RuntimeMode::current());

        $this->app->bind(PdfRenderer::class, function (): PdfRenderer {
            $chrome = config('remindwise.chrome_path');

            return new LaravelPdfRenderer(
                $this->app->make(RuntimeMode::class)->pdfDriver(),
                is_string($chrome) ? $chrome : null,
            );
        });
    }
}
