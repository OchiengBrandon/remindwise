<?php

declare(strict_types=1);

namespace App\Domain\Messaging\Http\Controllers;

use App\Domain\Messaging\Jobs\ProcessDeliveryReports;
use App\Domain\Messaging\Models\ChannelProvider;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Log;

/**
 * DLR push endpoint (spec 06 §4): unauthenticated by the provider, so the URL carries a per-provider
 * secret. Answers immediately and processes on the `critical` queue (Onfon does not retry).
 */
final class DeliveryReportController extends Controller
{
    public function __invoke(Request $request, string $provider, string $secret): Response
    {
        $row = ChannelProvider::acrossTenants()->find($provider);
        abort_unless($row !== null && hash_equals($row->dlr_secret, $secret), 404);

        $input = $request->all();
        Log::info('sms dlr received', ['provider' => $row->id, 'driver' => $row->driver_key, 'message_id' => $input['messageId'] ?? $input['MessageId'] ?? null, 'status' => $input['status'] ?? null]);
        dispatch(new ProcessDeliveryReports($row->id, $input))->onQueue('critical');

        return response('OK');
    }
}
