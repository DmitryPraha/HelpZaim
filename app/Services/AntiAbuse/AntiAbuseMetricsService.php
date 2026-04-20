<?php

namespace App\Services\AntiAbuse;

use App\Models\SecurityAuditEvent;

class AntiAbuseMetricsService
{
    /**
     * @return array{
     *     window_minutes:int,
     *     score_blocks:int,
     *     queue_guard_hits:int,
     *     total_events:int,
     *     trust_tier_distribution:array<string,int>,
     *     trust_tier_new_ratio:float
     * }
     */
    public function collect(int $windowMinutes): array
    {
        $windowMinutes = max(1, $windowMinutes);

        $events = SecurityAuditEvent::query()
            ->whereIn('action', ['abuse_blocked', 'abuse_warning'])
            ->where('created_at', '>=', now()->subMinutes($windowMinutes))
            ->orderByDesc('id')
            ->get(['action', 'context', 'created_at']);

        $scoreBlocks = 0;
        $queueGuardHits = 0;
        $trustDistribution = [
            'trusted' => 0,
            'new' => 0,
            'guest' => 0,
            'unknown' => 0,
        ];

        foreach ($events as $event) {
            $context = is_array($event->context) ? $event->context : [];
            $reason = (string) ($context['reason'] ?? '');
            $trustTier = strtolower((string) ($context['trust_tier'] ?? 'unknown'));

            if (! array_key_exists($trustTier, $trustDistribution)) {
                $trustTier = 'unknown';
            }
            $trustDistribution[$trustTier]++;

            if ($event->action === 'abuse_blocked' && $reason === 'score_threshold') {
                $scoreBlocks++;
            }

            if ($event->action === 'abuse_blocked' && $reason === 'queue_guard') {
                $queueGuardHits++;
            }
        }

        $trustTotal = array_sum($trustDistribution);
        $newRatio = $trustTotal > 0 ? ($trustDistribution['new'] / $trustTotal) : 0.0;

        return [
            'window_minutes' => $windowMinutes,
            'score_blocks' => $scoreBlocks,
            'queue_guard_hits' => $queueGuardHits,
            'total_events' => $events->count(),
            'trust_tier_distribution' => $trustDistribution,
            'trust_tier_new_ratio' => round($newRatio, 4),
        ];
    }

    /**
     * @param  array{
     *     score_blocks:int,
     *     queue_guard_hits:int,
     *     trust_tier_new_ratio:float
     * }  $metrics
     * @return array{triggered:bool,reasons:list<string>}
     */
    public function alertDecision(array $metrics): array
    {
        $reasons = [];

        if ($metrics['score_blocks'] >= (int) config('security.anti_abuse.monitoring.score_blocks_threshold', 20)) {
            $reasons[] = 'score_blocks_threshold_exceeded';
        }

        if ($metrics['queue_guard_hits'] >= (int) config('security.anti_abuse.monitoring.queue_guard_hits_threshold', 5)) {
            $reasons[] = 'queue_guard_hits_threshold_exceeded';
        }

        if ((float) $metrics['trust_tier_new_ratio'] >= (float) config('security.anti_abuse.monitoring.new_trust_ratio_threshold', 0.9)) {
            $reasons[] = 'new_trust_ratio_threshold_exceeded';
        }

        return [
            'triggered' => $reasons !== [],
            'reasons' => $reasons,
        ];
    }
}
