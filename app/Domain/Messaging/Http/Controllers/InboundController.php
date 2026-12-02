<?php

declare(strict_types=1);

namespace App\Domain\Messaging\Http\Controllers;

use App\Domain\Messaging\Models\ChannelProvider;
use App\Domain\Messaging\Support\KeywordHandler;
use App\Domain\Tenancy\Models\Tenant;
use App\Domain\Tenancy\Support\CurrentTenant;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * Inbound SMS (spec 08 §6 step 6, §7): opt-out / opt-in keywords. Field names are read from the
 * provider config `inbound.from_field` / `inbound.text_field` (common names are tried otherwise).
 */
final class InboundController extends Controller
{
    public function __invoke(Request $request, string $provider, string $secret, CurrentTenant $current, KeywordHandler $keywords): Response
    {
        $row = ChannelProvider::acrossTenants()->find($provider);
        abort_unless($row !== null && hash_equals($row->dlr_secret, $secret), 404);
        $tenant = Tenant::query()->findOrFail($row->tenant_id);

        $config = (array) (($row->config ?? [])['inbound'] ?? []);
        $from = $request->input((string) ($config['from_field'] ?? ''), $request->input('from', $request->input('msisdn', $request->input('MobileNumber', $request->input('phone')))));
        $text = $request->input((string) ($config['text_field'] ?? ''), $request->input('text', $request->input('message', $request->input('Message'))));

        if (is_string($from) && is_string($text)) {
            $current->runAs($tenant, fn (): mixed => $keywords->handle($from, $text));
        }

        return response('OK');
    }
}
