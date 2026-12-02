<?php

declare(strict_types=1);

namespace App\Domain\Identity\Support;

use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Active sessions of a user from the `sessions` table (session driver `database`, used in both
 * runtime modes so this list is always available).
 */
final class BrowserSessions
{
    /**
     * @return list<array{id: string, ip_address: string|null, browser: string, platform: string, is_mobile: bool, is_current: bool, last_active_at: string}>
     */
    public function for(User $user, ?string $currentSessionId): array
    {
        return array_values(DB::table('sessions')
            ->where('user_id', $user->getKey())
            ->orderByDesc('last_activity')
            ->get(['id', 'ip_address', 'user_agent', 'last_activity'])
            ->map(function (object $row) use ($currentSessionId): array {
                $agent = is_string($row->user_agent ?? null) ? $row->user_agent : '';

                return [
                    'id' => (string) $row->id,
                    'ip_address' => is_string($row->ip_address ?? null) ? $row->ip_address : null,
                    'browser' => $this->browser($agent),
                    'platform' => $this->platform($agent),
                    'is_mobile' => preg_match('/Mobile|Android|iPhone|iPad/i', $agent) === 1,
                    'is_current' => $row->id === $currentSessionId,
                    'last_active_at' => CarbonImmutable::createFromTimestamp((int) $row->last_activity)->toIso8601String(),
                ];
            })
            ->all());
    }

    public function revoke(User $user, string $sessionId): bool
    {
        return DB::table('sessions')->where('user_id', $user->getKey())->where('id', $sessionId)->delete() > 0;
    }

    public function revokeOthers(User $user, string $currentSessionId): int
    {
        return DB::table('sessions')->where('user_id', $user->getKey())->where('id', '!=', $currentSessionId)->delete();
    }

    private function browser(string $agent): string
    {
        return match (true) {
            str_contains($agent, 'Edg/') => 'Edge',
            str_contains($agent, 'OPR/') || str_contains($agent, 'Opera') => 'Opera',
            str_contains($agent, 'Firefox/') => 'Firefox',
            str_contains($agent, 'Chrome/') => 'Chrome',
            str_contains($agent, 'Safari/') => 'Safari',
            default => 'Unknown',
        };
    }

    private function platform(string $agent): string
    {
        return match (true) {
            str_contains($agent, 'Android') => 'Android',
            str_contains($agent, 'iPhone') || str_contains($agent, 'iPad') => 'iOS',
            str_contains($agent, 'Windows') => 'Windows',
            str_contains($agent, 'Mac OS X') || str_contains($agent, 'Macintosh') => 'macOS',
            str_contains($agent, 'Linux') => 'Linux',
            default => 'Unknown',
        };
    }
}
