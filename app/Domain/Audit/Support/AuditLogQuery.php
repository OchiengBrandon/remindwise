<?php

declare(strict_types=1);

namespace App\Domain\Audit\Support;

use App\Domain\Audit\Models\Activity;
use App\Domain\Platform\Models\PlatformUser;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/** Filterable, paginated audit trail for the audit viewers (tenant and platform). */
final class AuditLogQuery
{
    public const int PER_PAGE = 50;

    /**
     * @param  array{causer?: string|null, subject_type?: string|null, event?: string|null, from?: string|null, to?: string|null, search?: string|null}  $filters
     * @return LengthAwarePaginator<int, array<string, mixed>>
     */
    public function paginate(array $filters, ?bool $platformOnly = null, string $timezone = 'UTC'): LengthAwarePaginator
    {
        $query = Activity::query()->with('causer')->latest('created_at')->latest('id');

        if ($platformOnly === true) {
            $query->whereNull('tenant_id');
        }

        $this->apply($query, $filters, $timezone);

        $page = $query->paginate(self::PER_PAGE)->withQueryString();
        $operators = PlatformUser::query()
            ->whereKey($page->getCollection()->pluck('impersonated_by')->filter()->unique()->values()->all())
            ->pluck('name', 'id');

        /** @var LengthAwarePaginator<int, array<string, mixed>> $mapped */
        $mapped = $page->through(fn (Activity $activity): array => [
            'id' => $activity->id,
            'at' => $activity->created_at?->toIso8601String(),
            'event' => $activity->event,
            'description' => $activity->description,
            'subject_type' => $activity->subject_type === null ? null : class_basename($activity->subject_type),
            'subject_id' => $activity->subject_id,
            'causer' => $this->causerLabel($activity->causer),
            'causer_kind' => $activity->causer instanceof PlatformUser ? 'platform' : ($activity->causer instanceof User ? 'user' : 'system'),
            'impersonated_by' => $activity->impersonated_by === null ? null : ($operators[$activity->impersonated_by] ?? $activity->impersonated_by),
            'ip_address' => $activity->ip_address,
            'diff' => $activity->diff(),
            'extra' => collect($activity->properties?->toArray() ?? [])->except(['old', 'attributes'])->all(),
        ]);

        return $mapped;
    }

    /** @return array<int, string> */
    public function subjectTypes(?bool $platformOnly = null): array
    {
        return Activity::query()
            ->when($platformOnly === true, fn (Builder $q) => $q->whereNull('tenant_id'))
            ->whereNotNull('subject_type')
            ->distinct()
            ->pluck('subject_type')
            ->map(static fn (mixed $type): string => class_basename((string) $type))
            ->unique()
            ->sort()
            ->values()
            ->all();
    }

    /** @return array<int, string> */
    public function events(?bool $platformOnly = null): array
    {
        return Activity::query()
            ->when($platformOnly === true, fn (Builder $q) => $q->whereNull('tenant_id'))
            ->whereNotNull('event')
            ->distinct()
            ->orderBy('event')
            ->pluck('event')
            ->map(static fn (mixed $event): string => (string) $event)
            ->values()
            ->all();
    }

    /**
     * @param  Builder<Activity>  $query
     * @param  array{causer?: string|null, subject_type?: string|null, event?: string|null, from?: string|null, to?: string|null, search?: string|null}  $filters
     */
    private function apply(Builder $query, array $filters, string $timezone): void
    {
        if (($filters['causer'] ?? null) !== null && $filters['causer'] !== '') {
            $query->where('causer_id', $filters['causer']);
        }

        if (($filters['subject_type'] ?? null) !== null && $filters['subject_type'] !== '') {
            $query->where('subject_type', 'like', '%\\'.$filters['subject_type']);
        }

        if (($filters['event'] ?? null) !== null && $filters['event'] !== '') {
            $query->where('event', $filters['event']);
        }

        if (($filters['from'] ?? null) !== null && $filters['from'] !== '') {
            $query->where('created_at', '>=', CarbonImmutable::parse($filters['from'], $timezone)->startOfDay()->utc());
        }

        if (($filters['to'] ?? null) !== null && $filters['to'] !== '') {
            $query->where('created_at', '<=', CarbonImmutable::parse($filters['to'], $timezone)->endOfDay()->utc());
        }

        if (($filters['search'] ?? null) !== null && $filters['search'] !== '') {
            $term = $filters['search'];
            $query->where(fn (Builder $q) => $q->where('description', 'like', "%{$term}%")->orWhere('subject_id', $term));
        }
    }

    private function causerLabel(?Model $causer): ?string
    {
        return match (true) {
            $causer instanceof User, $causer instanceof PlatformUser => $causer->name,
            default => null,
        };
    }
}
