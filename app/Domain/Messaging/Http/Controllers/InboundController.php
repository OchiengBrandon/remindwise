<?php

declare(strict_types=1);

namespace App\Domain\Messaging\Http\Controllers;

use App\Domain\Messaging\Actions\ReceiveInbound;
use App\Domain\Messaging\Models\ChannelProvider;
use App\Domain\Tenancy\Models\Tenant;
use App\Domain\Tenancy\Support\CurrentTenant;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * Inbound SMS webhook (spec 08 §6 step 6): stores the reply in the inbox and runs keyword handling. Field names are read from the
 * provider config `inbound.from_field` / `inbound.text_field` / `inbound.id_field` (common names are tried otherwise).
 */
final class InboundController extends Controller
{
    public function __invoke(Request $request, string $provider, string $secret, CurrentTenant $current, ReceiveInbound $receive): Response
    {
        $row = ChannelProvider::acrossTenants()->find($provider);
        abort_unless($row !== null && hash_equals($row->dlr_secret, $secret), 404);
        $tenant = Tenant::query()->findOrFail($row->tenant_id);
        $row->forceFill(['last_inbound_at' => now()])->saveQuietly();

        $config = (array) (($row->config ?? [])['inbound'] ?? []);
        $from = $request->input((string) ($config['from_field'] ?? ''), $request->input('from', $request->input('msisdn', $request->input('MobileNumber', $request->input('phone')))));
        $text = $request->input((string) ($config['text_field'] ?? ''), $request->input('text', $request->input('message', $request->input('Message'))));
        $id = $request->input((string) ($config['id_field'] ?? ''), $request->input('id', $request->input('messageId', $request->input('MessageId'))));

        if (is_scalar($from) && is_string($text)) {
            $current->runAs($tenant, fn (): mixed => $receive->handle($row, (string) $from, $text, is_scalar($id) && (string) $id !== '' ? mb_substr((string) $id, 0, 100) : null));
        }

        return response('OK');
    }
}
