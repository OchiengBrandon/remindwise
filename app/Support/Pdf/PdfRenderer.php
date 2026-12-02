<?php

declare(strict_types=1);

namespace App\Support\Pdf;

/** Renders HTML to PDF bytes with the engine chosen by the runtime mode. */
interface PdfRenderer
{
    /**
     * @param  array{format?: string, landscape?: bool, margins?: array{top: float, right: float, bottom: float, left: float}}  $options
     */
    public function render(string $html, array $options = []): string;

    public function driver(): string;
}
