<?php

declare(strict_types=1);

namespace App\Domain\Messaging\Actions;

use App\Domain\Audit\Support\Audit;
use App\Domain\Live\Support\LiveStamps;
use App\Domain\Messaging\Models\Message;
use App\Domain\Tenancy\Support\CurrentTenant;
use Illuminate\Support\Collection;

/**
 * Removes failed outbound messages from the log (all, or those of one category or send), with their
 * timelines. The same set "Retry all failed" would send; the count is kept in the audit log.
 */
final readonly class DeleteFailedMessages
{
    public function __construct(private RetryFailedMessages $failed, private CurrentTenant $tenant, private LiveStamps $stamps) {}

    /**
     * @param  array{category?: string|null, batch?: string|null}  $filters
     * @return int messages deleted
     */
    public function handle(array $filters = []): int
    {
        $deleted = 0;
        $this->failed->query($filters)->select('id')->chunkById(500, function (Collection $messages) use (&$deleted): void {
            $deleted += Message::query()->whereIn('id', $messages->pluck('id'))->whereIn('status', RetryFailedMessages::BULK)->delete();
        });

        if ($deleted > 0) {
            Audit::record('messages.deleted', 'Failed messages deleted', null, auth()->user(), extra: ['count' => $deleted, 'filters' => array_filter($filters)]);
            $this->stamps->bumpTenant((string) $this->tenant->id(), 'messages');
        }

        return $deleted;
    }
}
