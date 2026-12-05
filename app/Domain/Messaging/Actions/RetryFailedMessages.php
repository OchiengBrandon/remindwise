<?php

declare(strict_types=1);

namespace App\Domain\Messaging\Actions;

use App\Domain\Audit\Support\Audit;
use App\Domain\Messaging\Models\Message;
use App\Domain\Messaging\Models\MessageEvent;
use App\Domain\Messaging\Support\OutboxKick;
use App\Support\Clock\Clock;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Puts failed outbound messages back in the queue (one at a time or all that match the log filters),
 * logs a `retry` event on each and starts sending straight away.
 */
final readonly class RetryFailedMessages
{
    /** Final statuses a single, deliberate retry may try again. */
    public const array RETRYABLE = ['failed', 'rejected', 'expired', 'unknown'];

    /**
     * "Retry all failed" takes exactly the Failed messages (the chip's count): rejections are the
     * provider refusing the number or content, which a blind bulk retry would only pay for again.
     */
    public const array BULK = ['failed'];

    public function __construct(private Clock $clock, private OutboxKick $kick) {}

    /**
     * @param  array{category?: string|null, batch?: string|null}  $filters
     * @return int messages queued again
     */
    public function handle(array $filters = []): int
    {
        $retried = 0;
        $this->query($filters)->chunkById(500, function (Collection $messages) use (&$retried): void {
            $ids = $messages->pluck('id');
            $now = $this->clock->now();
            $retried += Message::query()->whereIn('id', $ids)->whereIn('status', self::BULK)
                ->update(['status' => 'queued', 'scheduled_for' => $now, 'last_error_code' => null, 'last_error_message' => null, 'updated_at' => $now]);
            // One by one so the event gets its workspace and live screens hear about it.
            $ids->each(fn (string $id) => MessageEvent::query()->create(['message_id' => $id, 'type' => 'retry', 'at' => $now, 'data' => ['manual' => true, 'bulk' => true]]));
        });

        if ($retried > 0) {
            Audit::record('messages.retried', 'Failed messages queued again', null, auth()->user(), extra: ['count' => $retried, 'filters' => array_filter($filters)]);
            $this->kick->now();
        }

        return $retried;
    }

    /** @param array{category?: string|null, batch?: string|null} $filters */
    public function count(array $filters = []): int
    {
        return $this->query($filters)->count();
    }

    /**
     * @param  array{category?: string|null, batch?: string|null}  $filters
     * @return Builder<Message>
     */
    private function query(array $filters): Builder
    {
        return Message::query()->where('direction', 'outbound')->whereIn('status', self::BULK)
            ->when($filters['category'] ?? null, fn (Builder $q, string $c) => $q->where('category', $c))
            ->when($filters['batch'] ?? null, fn (Builder $q, string $b) => $q->where('batch_id', $b));
    }
}
