<?php

namespace App\Http\Middleware;

use App\Services\AntiAbuse\AbuseScoringService;
use App\Services\AntiAbuse\CaptchaVerifierService;
use App\Services\AntiAbuse\QueueGuardService;
use App\Services\SecurityAuditService;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;

class EnforceAntiAbuse
{
    public function __construct(
        private readonly AbuseScoringService $abuseScoring,
        private readonly QueueGuardService $queueGuard,
        private readonly CaptchaVerifierService $captcha,
        private readonly SecurityAuditService $audit,
    ) {
    }

    public function handle(Request $request, Closure $next): Response
    {
        if (! (bool) config('security.anti_abuse.enabled', true)) {
            return $next($request);
        }

        $action = (string) ($request->route()?->getName() ?? ($request->method().' '.$request->path()));
        $decision = $this->abuseScoring->evaluate($request, $action);

        if ($decision['blocked']) {
            $this->audit->record('abuse_blocked', 'blocked', $request, null, [
                'reason' => 'score_threshold',
                'score' => $decision['score'],
                'reasons' => $decision['reasons'],
                'trust_tier' => $decision['trust_tier'],
            ]);

            return $this->reject($request, trans('upload.form.errors.abuse_score_blocked', [], 'ru'));
        }

        if ($this->isUploadStore($request)) {
            $queueGuard = $this->queueGuard->checkAnalysisQueueGuard();
            if ($queueGuard['blocked']) {
                $this->abuseScoring->addPenalty($request, max(5, (int) config('security.anti_abuse.queue_guard.penalty_points', 15)));
                $this->audit->record('abuse_blocked', 'blocked', $request, null, [
                    'reason' => 'queue_guard',
                    'queue_depth' => $queueGuard['depth'],
                    'queue_max_depth' => $queueGuard['max_depth'],
                ]);

                return $this->reject($request, trans('upload.form.errors.queue_overloaded', [], 'ru'));
            }

            $throttle = $this->abuseScoring->checkUploadThrottling($request);
            if ($throttle['blocked']) {
                $this->abuseScoring->addPenalty($request, max(5, (int) config('security.anti_abuse.upload_throttling.penalty_points', 10)));
                $this->audit->record('abuse_blocked', 'blocked', $request, null, [
                    'reason' => $throttle['reason'],
                    'counter' => $throttle['value'],
                    'limit' => $throttle['limit'],
                ]);

                return $this->reject($request, trans('upload.form.errors.upload_rate_exceeded', [], 'ru'));
            }

            if ($this->shouldRequireCaptcha($request, (string) $decision['trust_tier']) && ! $this->captcha->verify($request)) {
                $this->abuseScoring->addPenalty($request, max(5, (int) config('security.anti_abuse.progressive_trust.captcha_penalty_points', 10)));
                $this->audit->record('abuse_blocked', 'blocked', $request, null, [
                    'reason' => 'captcha_required_or_invalid',
                    'trust_tier' => $decision['trust_tier'],
                ]);

                return $this->reject($request, trans('upload.form.errors.captcha_required', [], 'ru'));
            }
        }

        $warningThreshold = max(1, (int) config('security.anti_abuse.scoring.warning_threshold', 60));
        if ((int) $decision['score'] >= $warningThreshold) {
            $this->audit->record('abuse_warning', 'observed', $request, null, [
                'score' => $decision['score'],
                'reasons' => $decision['reasons'],
                'trust_tier' => $decision['trust_tier'],
            ]);
        }

        /** @var Response $response */
        $response = $next($request);

        if ($this->isUploadStore($request) && $response->getStatusCode() < 400) {
            $this->abuseScoring->recordSuccessfulUpload($request);
        }

        return $response;
    }

    private function shouldRequireCaptcha(Request $request, string $trustTier): bool
    {
        if (! (bool) config('security.anti_abuse.progressive_trust.enabled', true)) {
            return false;
        }

        if ($trustTier === 'trusted' || $trustTier === 'disabled') {
            return false;
        }

        if (! (bool) config('security.anti_abuse.progressive_trust.apply_to_guests', false)) {
            return false;
        }

        return (bool) config(
            'security.anti_abuse.progressive_trust.captcha_required_for_new_visitors',
            config('security.anti_abuse.progressive_trust.captcha_required_for_new_users', false)
        );
    }

    private function isUploadStore(Request $request): bool
    {
        return $request->routeIs('upload.store');
    }

    private function reject(Request $request, string $message): Response
    {
        if ($this->isUploadStore($request)) {
            throw ValidationException::withMessages([
                'document' => [$message],
            ]);
        }

        if ($request->expectsJson()) {
            return response()->json(['message' => $message], Response::HTTP_TOO_MANY_REQUESTS);
        }

        abort(Response::HTTP_TOO_MANY_REQUESTS, $message);
    }
}
