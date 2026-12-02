<?php

declare(strict_types=1);

namespace App\Domain\Ops\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

/** "What's new": the release notes (CHANGELOG.md, shipped with every release) for signed-in users and operators. */
final class ChangelogController extends Controller
{
    public function __invoke(Request $request): Response
    {
        $path = base_path('CHANGELOG.md');
        $markdown = is_file($path) ? (string) file_get_contents($path) : '';

        return Inertia::render($request->routeIs('platform.*') ? 'platform/changelog' : 'changelog', [
            // Repository-authored file; raw HTML and unsafe links are stripped anyway.
            'html' => (string) Str::markdown($markdown, ['html_input' => 'strip', 'allow_unsafe_links' => false]),
        ]);
    }
}
