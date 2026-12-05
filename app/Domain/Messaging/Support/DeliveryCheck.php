<?php

declare(strict_types=1);

namespace App\Domain\Messaging\Support;

use App\Domain\Messaging\Actions\SendBulk;
use App\Domain\Messaging\Models\Message;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

/**
 * "Who never got it?" for one send (batch): the recipients of that send whose message did not reach
 * the network, leaving out anyone who got the very same text from another send, or any text from a
 * re-send of this send (an edited re-send counts as received).
 */
final class DeliveryCheck
{
    /** Statuses that mean the provider took the message. */
    public const array REACHED = ['submitted', 'sent', 'delivered'];

    /** How many recent sends the picker lists. */
    private const int RECENT_SENDS = 50;

    /**
     * Recent sends, newest first, with how many of their messages reached the network.
     *
     * @return list<array{batch: string, at: string, total: int, reached: int, missing: int, category: string, body: string}>
     */
    public function sends(): array
    {
        $rows = Message::query()->where('direction', 'outbound')->whereNotNull('batch_id')
            ->select('batch_id')
            ->selectRaw('min(created_at) as first_at, count(*) as total, min(id) as sample_id')
            ->selectRaw('sum(case when status in ('.implode(',', array_fill(0, count(self::REACHED), '?')).') then 1 else 0 end) as reached', self::REACHED)
            ->groupBy('batch_id')->latest('first_at')->limit(self::RECENT_SENDS)->toBase()->get();

        $samples = Message::query()->whereIn('id', $rows->pluck('sample_id')->all())->get(['id', 'body_rendered', 'category'])->keyBy('id');

        return array_values($rows->map(function (object $row) use ($samples): array {
            $sample = $samples->get($row->sample_id);
            $total = (int) $row->total;
            $reached = (int) $row->reached;

            return [
                'batch' => (string) $row->batch_id,
                'at' => (string) $row->first_at,
                'total' => $total,
                'reached' => $reached,
                'missing' => $total - $reached,
                'category' => (string) ($sample->category ?? ''),
                'body' => (string) ($sample->body_rendered ?? ''),
            ];
        })->all());
    }

    /**
     * Messages of the send that never reached the recipient, newest status first.
     *
     * @return Collection<int, Message>
     */
    public function missing(string $batch): Collection
    {
        $table = (new Message)->getTable();

        return Message::query()->with('person')->where('batch_id', $batch)->where('direction', 'outbound')
            ->whereNotIn('status', self::REACHED)
            // Received elsewhere: the same text from any send, or any text from a re-send of this send.
            ->whereNotExists(function ($q) use ($table, $batch): void {
                $q->select(DB::raw(1))->from($table.' as other')
                    ->whereColumn('other.tenant_id', $table.'.tenant_id')
                    ->whereColumn('other.to_address_hash', $table.'.to_address_hash')
                    ->where('other.direction', 'outbound')
                    ->whereIn('other.status', self::REACHED)
                    ->where(fn ($w) => $w->whereColumn('other.body_rendered', $table.'.body_rendered')
                        ->orWhere(fn ($r) => $r->where('other.source_type', SendBulk::RESEND_SOURCE)->where('other.source_id', $batch)));
            })
            ->orderBy('status')->orderBy('id')->get();
    }
}
