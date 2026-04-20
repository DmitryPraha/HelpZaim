<?php

namespace App\Services\AntiAbuse;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Redis;
use Throwable;

class QueueGuardService
{
    /**
     * @return array{enabled:bool,blocked:bool,depth:int|null,max_depth:int}
     */
    public function checkAnalysisQueueGuard(): array
    {
        $enabled = (bool) config('security.anti_abuse.queue_guard.enabled', true);
        $maxDepth = max(1, (int) config('security.anti_abuse.queue_guard.analysis_queue_max_depth', 500));

        if (! $enabled) {
            return [
                'enabled' => false,
                'blocked' => false,
                'depth' => null,
                'max_depth' => $maxDepth,
            ];
        }

        $depth = $this->analysisQueueDepth();

        return [
            'enabled' => true,
            'blocked' => $depth !== null && $depth >= $maxDepth,
            'depth' => $depth,
            'max_depth' => $maxDepth,
        ];
    }

    private function analysisQueueDepth(): ?int
    {
        $connectionName = (string) config('security.queue.connection', config('queue.default'));
        $queueName = (string) config('security.queue.analysis_queue', 'document-analysis');
        $connectionConfig = (array) config('queue.connections.'.$connectionName, []);
        $driver = (string) ($connectionConfig['driver'] ?? '');

        try {
            if ($driver === 'database') {
                $table = (string) ($connectionConfig['table'] ?? 'jobs');

                return (int) DB::table($table)->where('queue', $queueName)->count();
            }

            if ($driver === 'redis') {
                $redisConnection = (string) ($connectionConfig['connection'] ?? 'default');
                $listKey = 'queues:'.$queueName;

                return (int) Redis::connection($redisConnection)->llen($listKey);
            }
        } catch (Throwable) {
            return null;
        }

        return null;
    }
}
