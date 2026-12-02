<?php

declare(strict_types=1);

namespace App\Domain\Ops\Support;

use App\Support\Clock\Clock;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\ConnectionResolverInterface;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Str;

/**
 * Read model over the failed-jobs table (driver `database-uuids`, spec 20 §3) for System Health.
 * Retrying and forgetting go through the framework's queue:retry / queue:forget commands.
 */
final readonly class FailedJobs
{
    public function __construct(private ConnectionResolverInterface $db, private Clock $clock) {}

    public function count(): int
    {
        return $this->query()->count();
    }

    public function countSince(int $hours): int
    {
        return $this->query()->where('failed_at', '>=', $this->clock->now()->subHours($hours)->toDateTimeString())->count();
    }

    /**
     * @return LengthAwarePaginator<int, array{uuid: string, queue: string, connection: string, job: string, tenant_id: string|null, exception: string, failed_at: string}>
     */
    public function paginate(?string $queue, ?string $search, int $perPage): LengthAwarePaginator
    {
        return $this->query()
            ->when($queue !== null && $queue !== '', fn (Builder $q) => $q->where('queue', $queue))
            ->when($search !== null && $search !== '', fn (Builder $q) => $q->where(fn (Builder $w) => $w
                ->where('payload', 'like', '%'.$search.'%')
                ->orWhere('exception', 'like', '%'.$search.'%')))
            ->latest('failed_at')
            ->paginate($perPage)
            ->through(fn (object $row): array => $this->present(get_object_vars($row)));
    }

    public function exists(string $uuid): bool
    {
        return $this->query()->where('uuid', $uuid)->exists();
    }

    /**
     * @param  array<string, mixed>  $row
     * @return array{uuid: string, queue: string, connection: string, job: string, tenant_id: string|null, exception: string, failed_at: string}
     */
    private function present(array $row): array
    {
        $payload = json_decode((string) ($row['payload'] ?? '{}'), true);
        $payload = is_array($payload) ? $payload : [];

        return [
            'uuid' => (string) $row['uuid'],
            'queue' => (string) $row['queue'],
            'connection' => (string) $row['connection'],
            'job' => is_string($payload['displayName'] ?? null) ? $payload['displayName'] : __('Unknown job'),
            'tenant_id' => $this->tenantId($payload),
            'exception' => Str::limit(strtok((string) $row['exception'], "\n") ?: '', 300),
            'failed_at' => (string) $row['failed_at'],
        ];
    }

    /**
     * The tenant travels in the dehydrated Laravel Context (TenantAware restores it from there).
     *
     * @param  array<mixed>  $payload
     */
    private function tenantId(array $payload): ?string
    {
        $context = $payload['illuminate:log:context']['data']['tenant_id'] ?? null;
        if (! is_string($context)) {
            return null;
        }

        $value = @unserialize($context, ['allowed_classes' => false]);

        return is_string($value) ? $value : null;
    }

    private function query(): Builder
    {
        $config = config()->array('queue.failed');

        return $this->db->connection(is_string($config['database'] ?? null) ? $config['database'] : null)
            ->table(is_string($config['table'] ?? null) ? $config['table'] : 'failed_jobs');
    }
}
