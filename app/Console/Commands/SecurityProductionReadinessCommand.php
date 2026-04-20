<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;

class SecurityProductionReadinessCommand extends Command
{
    protected $signature = 'security:production-readiness {--strict : Exit with non-zero code when required checks fail}';

    protected $description = 'Validate production-focused security configuration (captcha, alerting, metrics, trusted proxies).';

    public function handle(): int
    {
        $checks = $this->checks();

        $rows = [];
        $hasFailures = false;

        foreach ($checks as $check) {
            $status = $check['passed'] ? 'OK' : ($check['required'] ? 'FAIL' : 'WARN');
            $rows[] = [$check['key'], $status, $check['expected'], $check['actual']];

            if (! $check['passed'] && $check['required']) {
                $hasFailures = true;
            }
        }

        $this->table(['check', 'status', 'expected', 'actual'], $rows);

        if ($hasFailures) {
            $this->error('Production readiness has required failures.');
        } else {
            $this->info('Production readiness checks passed.');
        }

        if ((bool) $this->option('strict') && $hasFailures) {
            return self::FAILURE;
        }

        return self::SUCCESS;
    }

    /**
     * @return array<int, array{key:string,required:bool,expected:string,actual:string,passed:bool}>
     */
    private function checks(): array
    {
        $captchaEnabled = (bool) config('security.anti_abuse.captcha.enabled', false);
        $turnstileSiteKey = trim((string) config('security.anti_abuse.captcha.turnstile.site_key', ''));
        $turnstileSecret = trim((string) config('security.anti_abuse.captcha.turnstile.secret', ''));
        $alertingEnabled = (bool) config('security.anti_abuse.monitoring.alerting_enabled', false);
        $metricsWebhook = trim((string) config('security.anti_abuse.monitoring.metrics_webhook_url', ''));
        $statsdEnabled = (bool) config('security.anti_abuse.monitoring.statsd.enabled', false);
        $trustedProxies = trim((string) env('TRUSTED_PROXIES', ''));
        $documentAnalysisDriver = (string) config('security.document_analysis.driver', 'local');
        $javaBaseUrl = trim((string) config('services.java_refund.base_url', ''));
        $javaToken = trim((string) config('services.java_refund.token', ''));
        $javaAutoStartLocal = (bool) config('security.document_analysis.java_api.auto_start_local', false);
        $javaCliFallback = (bool) config('security.document_analysis.java_api.cli_fallback_enabled', false);
        $javaHealthFailClosed = (bool) config('security.document_analysis.java_api.healthcheck_fail_closed', false);
        $sessionDriver = (string) config('session.driver', '');
        $sessionSecureCookie = (bool) config('session.secure', false);

        return [
            [
                'key' => 'DOCUMENT_ANALYSIS_DRIVER',
                'required' => true,
                'expected' => 'java_api',
                'actual' => $documentAnalysisDriver !== '' ? $documentAnalysisDriver : 'empty',
                'passed' => $documentAnalysisDriver === 'java_api',
            ],
            [
                'key' => 'JAVA_REFUND_BASE_URL',
                'required' => true,
                'expected' => 'non-empty internal service URL',
                'actual' => $javaBaseUrl !== '' ? $javaBaseUrl : 'empty',
                'passed' => $javaBaseUrl !== '',
            ],
            [
                'key' => 'JAVA_REFUND_TOKEN',
                'required' => true,
                'expected' => 'non-empty',
                'actual' => $javaToken !== '' ? 'configured' : 'empty',
                'passed' => $javaToken !== '',
            ],
            [
                'key' => 'JAVA_HEALTHCHECK_FAIL_CLOSED',
                'required' => true,
                'expected' => 'true',
                'actual' => $javaHealthFailClosed ? 'true' : 'false',
                'passed' => $javaHealthFailClosed,
            ],
            [
                'key' => 'JAVA_AUTO_START_LOCAL_IN_PRODUCTION',
                'required' => true,
                'expected' => 'false',
                'actual' => $javaAutoStartLocal ? 'true' : 'false',
                'passed' => ! $javaAutoStartLocal,
            ],
            [
                'key' => 'JAVA_CLI_FALLBACK_IN_PRODUCTION',
                'required' => false,
                'expected' => 'false',
                'actual' => $javaCliFallback ? 'true' : 'false',
                'passed' => ! $javaCliFallback,
            ],
            [
                'key' => 'SESSION_DRIVER',
                'required' => true,
                'expected' => 'redis or database',
                'actual' => $sessionDriver !== '' ? $sessionDriver : 'empty',
                'passed' => in_array($sessionDriver, ['redis', 'database'], true),
            ],
            [
                'key' => 'SESSION_SECURE_COOKIE',
                'required' => true,
                'expected' => 'true',
                'actual' => $sessionSecureCookie ? 'true' : 'false',
                'passed' => $sessionSecureCookie,
            ],
            [
                'key' => 'ANTI_ABUSE_CAPTCHA_ENABLED',
                'required' => true,
                'expected' => 'true',
                'actual' => $captchaEnabled ? 'true' : 'false',
                'passed' => $captchaEnabled,
            ],
            [
                'key' => 'TURNSTILE_SITE_KEY',
                'required' => true,
                'expected' => 'non-empty',
                'actual' => $turnstileSiteKey !== '' ? 'configured' : 'empty',
                'passed' => $turnstileSiteKey !== '',
            ],
            [
                'key' => 'TURNSTILE_SECRET_KEY',
                'required' => true,
                'expected' => 'non-empty',
                'actual' => $turnstileSecret !== '' ? 'configured' : 'empty',
                'passed' => $turnstileSecret !== '',
            ],
            [
                'key' => 'ANTI_ABUSE_ALERTING_ENABLED',
                'required' => true,
                'expected' => 'true',
                'actual' => $alertingEnabled ? 'true' : 'false',
                'passed' => $alertingEnabled,
            ],
            [
                'key' => 'ANTI_ABUSE_METRICS_EXPORT',
                'required' => true,
                'expected' => 'metrics_webhook or statsd enabled',
                'actual' => $metricsWebhook !== '' ? 'webhook' : ($statsdEnabled ? 'statsd' : 'none'),
                'passed' => $metricsWebhook !== '' || $statsdEnabled,
            ],
            [
                'key' => 'TRUSTED_PROXIES',
                'required' => false,
                'expected' => '* or explicit proxy CIDRs',
                'actual' => $trustedProxies === '' ? 'empty' : $trustedProxies,
                'passed' => $trustedProxies !== '',
            ],
        ];
    }
}
