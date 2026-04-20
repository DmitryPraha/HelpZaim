<?php

namespace App\Services\AntiAbuse;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

class AbuseScoringService
{
    /**
     * @return array{
     *     blocked:bool,
     *     score:int,
     *     reasons:list<string>,
     *     trust_tier:string,
     *     subject_scores:array<string, int>
     * }
     */
    public function evaluate(Request $request, string $action): array
    {
        $subjects = $this->subjects($request);
        $subjectScores = [];
        $reasons = [];
        $blocked = false;

        foreach ($subjects as $subject) {
            $result = $this->evaluateSubject($subject, $request, $action);
            $subjectScores[$subject] = $result['score'];
            $blocked = $blocked || $result['blocked'];
            $reasons = array_merge($reasons, $result['reasons']);
        }

        return [
            'blocked' => $blocked,
            'score' => (int) (empty($subjectScores) ? 0 : max($subjectScores)),
            'reasons' => array_values(array_unique($reasons)),
            'trust_tier' => $this->trustTier($request),
            'subject_scores' => $subjectScores,
        ];
    }

    /**
     * @return array{
     *     blocked:bool,
     *     reason:string,
     *     key:string,
     *     value:int,
     *     limit:int
     * }
     */
    public function checkUploadThrottling(Request $request): array
    {
        if (! (bool) config('security.anti_abuse.upload_throttling.enabled', true)) {
            return [
                'blocked' => false,
                'reason' => '',
                'key' => '',
                'value' => 0,
                'limit' => 0,
            ];
        }

        $ipLimit = max(1, (int) config('security.anti_abuse.upload_throttling.ip_uploads_per_minute', 5));
        $ipWindow = 60;
        $ipBucket = intdiv(now()->timestamp, $ipWindow);
        $ipKey = 'upload:ip:'.sha1((string) ($request->ip() ?? 'unknown')).':'.$ipBucket;
        $ipCount = $this->incrementCounter($ipKey, $ipWindow + 5);

        if ($ipCount > $ipLimit) {
            return [
                'blocked' => true,
                'reason' => 'ip_upload_rate_exceeded',
                'key' => $ipKey,
                'value' => $ipCount,
                'limit' => $ipLimit,
            ];
        }

        $visitorLimit = max(1, (int) config('security.anti_abuse.upload_throttling.visitor_uploads_per_hour', 20));
        $visitorWindow = 3600;
        $visitorBucket = intdiv(now()->timestamp, $visitorWindow);
        $visitorKey = 'upload:visitor:'.sha1($this->visitorIdentifier($request)).':'.$visitorBucket;
        $visitorCount = $this->incrementCounter($visitorKey, $visitorWindow + 15);

        if ($visitorCount > $visitorLimit) {
            return [
                'blocked' => true,
                'reason' => 'visitor_upload_rate_exceeded',
                'key' => $visitorKey,
                'value' => $visitorCount,
                'limit' => $visitorLimit,
            ];
        }

        return [
            'blocked' => false,
            'reason' => '',
            'key' => '',
            'value' => 0,
            'limit' => 0,
        ];
    }

    public function addPenalty(Request $request, int $points): void
    {
        if ($points <= 0) {
            return;
        }

        foreach ($this->subjects($request) as $subject) {
            $score = $this->currentScore($subject);
            $this->storeScore($subject, min(1000, $score + $points));
            $this->incrementCounter($this->scoreKey($subject, 'blocks'), $this->scoreTtlSeconds());
        }
    }

    public function recordSuccessfulUpload(Request $request): void
    {
        foreach ($this->subjects($request) as $subject) {
            $decay = max(0, (int) config('security.anti_abuse.scoring.decay_on_success', 15));
            $score = $this->currentScore($subject);
            $this->storeScore($subject, max(0, $score - $decay));
        }

        $successKey = $this->visitorSuccessKey($request);
        $ttl = max(3600, (int) config('security.anti_abuse.progressive_trust.success_window_seconds', 86400 * 30));
        $this->incrementCounter($successKey, $ttl);
    }

    public function trustTier(Request $request): string
    {
        if (! (bool) config('security.anti_abuse.progressive_trust.enabled', true)) {
            return 'disabled';
        }

        $threshold = max(1, (int) config('security.anti_abuse.progressive_trust.trusted_after_successful_uploads', 5));
        $trustedScore = max(0, (int) config('security.anti_abuse.progressive_trust.trusted_max_score', 40));
        $visitorId = $this->visitorIdentifier($request);
        $successCount = (int) Cache::get($this->visitorSuccessKey($request), 0);
        $score = $this->currentScore($this->subjectKey('visitor', $visitorId));

        return ($successCount >= $threshold && $score <= $trustedScore) ? 'trusted' : 'new';
    }

    /**
     * @return array{blocked:bool, score:int, reasons:list<string>}
     */
    private function evaluateSubject(string $subject, Request $request, string $action): array
    {
        $score = $this->currentScore($subject);
        $delta = 0;
        $reasons = [];

        $ua = mb_strtolower(trim((string) $request->userAgent()));
        $patterns = (array) config('security.anti_abuse.scoring.suspicious_user_agents', []);
        foreach ($patterns as $pattern) {
            $needle = mb_strtolower(trim((string) $pattern));
            if ($needle !== '' && str_contains($ua, $needle)) {
                $penalty = max(1, (int) config('security.anti_abuse.scoring.suspicious_user_agent_penalty', 30));
                $delta += $penalty;
                $reasons[] = 'suspicious_user_agent';
                break;
            }
        }

        $reqWindow = max(10, (int) config('security.anti_abuse.scoring.request_rate_window_seconds', 60));
        $reqThreshold = max(1, (int) config('security.anti_abuse.scoring.request_rate_threshold', 120));
        $reqBucket = intdiv(now()->timestamp, $reqWindow);
        $reqKey = $this->scoreKey($subject, 'req:'.$reqBucket);
        $reqCount = $this->incrementCounter($reqKey, $reqWindow + 5);
        if ($reqCount > $reqThreshold) {
            $penalty = max(1, (int) config('security.anti_abuse.scoring.high_rate_penalty', 20));
            $delta += min(50, $penalty + (($reqCount - $reqThreshold) * 2));
            $reasons[] = 'high_request_rate';
        }

        if ($this->shouldApplyRepeatedActionPenalty($request)) {
            $actionWindow = max(30, (int) config('security.anti_abuse.scoring.repeated_action_window_seconds', 300));
            $actionThreshold = max(1, (int) config('security.anti_abuse.scoring.repeated_action_threshold', 25));
            $actionHash = sha1($action);
            $actionCount = $this->incrementCounter($this->scoreKey($subject, 'action:'.$actionHash), $actionWindow + 5);
            if ($actionCount > $actionThreshold) {
                $delta += max(1, (int) config('security.anti_abuse.scoring.repeated_action_penalty', 20));
                $reasons[] = 'repeated_action';
            }
        }

        $priorBlocks = (int) Cache::get($this->scoreKey($subject, 'blocks'), 0);
        if ($priorBlocks > 0) {
            $penalty = max(1, (int) config('security.anti_abuse.scoring.prior_blocks_penalty', 10));
            $delta += min(30, $priorBlocks * $penalty);
            $reasons[] = 'prior_block_history';
        }

        $score = min(1000, max(0, $score + $delta));
        $this->storeScore($subject, $score);

        $blockThreshold = max(1, (int) config('security.anti_abuse.scoring.block_threshold', 100));
        $blocked = $score >= $blockThreshold;

        if ($blocked) {
            $this->incrementCounter($this->scoreKey($subject, 'blocks'), $this->scoreTtlSeconds());
        }

        return [
            'blocked' => $blocked,
            'score' => $score,
            'reasons' => $reasons,
        ];
    }

    /**
     * @return list<string>
     */
    private function subjects(Request $request): array
    {
        $subjects = [];
        $ip = (string) ($request->ip() ?? 'unknown');
        $subjects[] = $this->subjectKey('ip', $ip);
        $subjects[] = $this->subjectKey('visitor', $this->visitorIdentifier($request));

        return array_values(array_unique($subjects));
    }

    private function subjectKey(string $type, string $value): string
    {
        return $type.':'.sha1($value);
    }

    private function currentScore(string $subject): int
    {
        return (int) Cache::get($this->scoreKey($subject, 'score'), 0);
    }

    private function storeScore(string $subject, int $score): void
    {
        Cache::put($this->scoreKey($subject, 'score'), $score, now()->addSeconds($this->scoreTtlSeconds()));
    }

    private function incrementCounter(string $key, int $ttlSeconds): int
    {
        Cache::add($key, 0, now()->addSeconds($ttlSeconds));
        $value = (int) Cache::increment($key);
        Cache::put($key, $value, now()->addSeconds($ttlSeconds));

        return $value;
    }

    private function scoreKey(string $subject, string $suffix): string
    {
        return 'abuse:'.$subject.':'.$suffix;
    }

    private function visitorSuccessKey(Request $request): string
    {
        return 'abuse:visitor:'.sha1($this->visitorIdentifier($request)).':successful_uploads';
    }

    private function scoreTtlSeconds(): int
    {
        return max(300, (int) config('security.anti_abuse.scoring.score_ttl_seconds', 86400));
    }

    private function shouldApplyRepeatedActionPenalty(Request $request): bool
    {
        // Status/review/download polling uses GET and is expected to repeat.
        // Protect those routes with dedicated rate limits instead of abuse score penalties.
        return ! $request->isMethodSafe();
    }

    private function visitorIdentifier(Request $request): string
    {
        if ($request->hasSession()) {
            $session = $request->session();
            $stored = $session->get('anti_abuse.visitor_id');

            if (is_string($stored) && $stored !== '') {
                return $stored;
            }

            $generated = (string) Str::uuid();
            $session->put('anti_abuse.visitor_id', $generated);

            return $generated;
        }

        return implode(':', [
            (string) ($request->ip() ?? 'unknown'),
            sha1((string) $request->userAgent()),
        ]);
    }
}
