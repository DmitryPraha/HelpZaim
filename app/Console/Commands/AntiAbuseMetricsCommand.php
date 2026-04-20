<?php

namespace App\Console\Commands;

use App\Services\AntiAbuse\AntiAbuseMetricsService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

class AntiAbuseMetricsCommand extends Command
{
    protected $signature = 'security:anti-abuse-metrics {--window-minutes=} {--alert}';

    protected $description = 'Collect anti-abuse metrics and optionally emit alerts.';

    public function __construct(
        private readonly AntiAbuseMetricsService $metrics,
    ) {
        parent::__construct();
    }

    public function handle(): int
    {
        if (! (bool) config('security.anti_abuse.monitoring.enabled', true)) {
            $this->line('anti-abuse monitoring is disabled');

            return self::SUCCESS;
        }

        $window = $this->option('window-minutes');
        $windowMinutes = is_numeric($window)
            ? (int) $window
            : (int) config('security.anti_abuse.monitoring.window_minutes', 15);

        $data = $this->metrics->collect($windowMinutes);
        $decision = $this->metrics->alertDecision($data);

        $this->table(
            ['metric', 'value'],
            [
                ['window_minutes', $data['window_minutes']],
                ['score_blocks', $data['score_blocks']],
                ['queue_guard_hits', $data['queue_guard_hits']],
                ['total_events', $data['total_events']],
                ['trust_tier_new_ratio', $data['trust_tier_new_ratio']],
            ]
        );

        $this->line('trust_tier_distribution='.json_encode($data['trust_tier_distribution'], JSON_UNESCAPED_UNICODE));

        $this->emitMetricsSnapshot($data);

        $shouldAlert = (bool) $this->option('alert')
            || ((bool) config('security.anti_abuse.monitoring.alerting_enabled', false) && $decision['triggered']);

        if ($shouldAlert && $decision['triggered']) {
            $this->emitAlert($data, $decision['reasons']);
            $this->warn('Anti-abuse alert triggered: '.implode(', ', $decision['reasons']));
        }

        return self::SUCCESS;
    }

    /**
     * @param  array<string, mixed>  $metrics
     */
    private function emitMetricsSnapshot(array $metrics): void
    {
        $this->emitStatsdMetrics($metrics);

        $webhook = trim((string) config('security.anti_abuse.monitoring.metrics_webhook_url', ''));
        if ($webhook === '') {
            return;
        }

        try {
            Http::timeout(5)->post($webhook, [
                'event' => 'anti_abuse_metrics',
                'metrics' => $metrics,
                'generated_at' => now()->toIso8601String(),
            ]);
        } catch (Throwable $exception) {
            Log::error('Failed to send anti-abuse metrics webhook', [
                'message' => $exception->getMessage(),
            ]);
        }
    }

    /**
     * @param  array<string, mixed>  $metrics
     */
    private function emitStatsdMetrics(array $metrics): void
    {
        if (! (bool) config('security.anti_abuse.monitoring.statsd.enabled', false)) {
            return;
        }

        $host = trim((string) config('security.anti_abuse.monitoring.statsd.host', '127.0.0.1'));
        $port = max(1, (int) config('security.anti_abuse.monitoring.statsd.port', 8125));
        $prefix = trim((string) config('security.anti_abuse.monitoring.statsd.prefix', 'helpzaim.anti_abuse'), '.');

        $socket = @fsockopen('udp://'.$host, $port, $errno, $errstr, 1.0);
        if (! is_resource($socket)) {
            Log::warning('Failed to connect to statsd for anti-abuse metrics', [
                'host' => $host,
                'port' => $port,
                'error' => $errstr ?: $errno,
            ]);

            return;
        }

        $gauges = [
            'score_blocks' => (float) ($metrics['score_blocks'] ?? 0),
            'queue_guard_hits' => (float) ($metrics['queue_guard_hits'] ?? 0),
            'total_events' => (float) ($metrics['total_events'] ?? 0),
            'trust_tier_new_ratio' => (float) ($metrics['trust_tier_new_ratio'] ?? 0),
        ];

        $distribution = (array) ($metrics['trust_tier_distribution'] ?? []);
        foreach ($distribution as $tier => $count) {
            $safeTier = preg_replace('/[^a-z0-9_]+/i', '_', strtolower((string) $tier)) ?: 'unknown';
            $gauges['trust_tier.count.'.$safeTier] = (float) $count;
        }

        foreach ($gauges as $name => $value) {
            $metricName = ($prefix !== '' ? $prefix.'.' : '').$name;
            $payload = sprintf("%s:%s|g\n", $metricName, rtrim(rtrim(sprintf('%.6F', $value), '0'), '.'));
            @fwrite($socket, $payload);
        }

        @fclose($socket);
    }

    /**
     * @param  array<string, mixed>  $metrics
     * @param  list<string>  $reasons
     */
    private function emitAlert(array $metrics, array $reasons): void
    {
        $payload = [
            'event' => 'anti_abuse_alert',
            'reasons' => $reasons,
            'metrics' => $metrics,
            'generated_at' => now()->toIso8601String(),
        ];

        $webhook = trim((string) config('security.anti_abuse.monitoring.webhook_url', ''));
        if ($webhook === '') {
            Log::warning('Anti-abuse alert', $payload);

            return;
        }

        try {
            Http::timeout(5)->post($webhook, $payload);
        } catch (Throwable $exception) {
            Log::error('Failed to send anti-abuse alert webhook', [
                'message' => $exception->getMessage(),
            ]);
        }
    }
}
