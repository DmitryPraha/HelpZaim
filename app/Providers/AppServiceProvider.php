<?php

namespace App\Providers;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        RateLimiter::for('upload-form', function (Request $request): array {
            if (app()->environment(['local', 'testing'])) {
                return [
                    Limit::perMinute(100000)
                        ->by('local|'.$this->fingerprint($request)),
                ];
            }

            return [
                Limit::perMinute((int) config('security.rate_limits.upload_form_per_minute', 10))
                    ->by($this->fingerprint($request)),
            ];
        });

        RateLimiter::for('upload-flow', function (Request $request): array {
            if (app()->environment(['local', 'testing'])) {
                return [
                    Limit::perMinute(100000)
                        ->by('local|'.$this->fingerprint($request).'|'.($request->route('uuid') ?? 'global')),
                ];
            }

            $isStatusPollRoute = $request->routeIs('upload.show');
            $perMinute = $isStatusPollRoute
                ? (int) config('security.rate_limits.upload_status_poll_per_minute', 600)
                : (int) config('security.rate_limits.upload_flow_per_minute', 90);

            return [
                Limit::perMinute($perMinute)
                    ->by($this->fingerprint($request).'|'.($request->route('uuid') ?? 'global')),
            ];
        });

        RateLimiter::for('upload-downloads', function (Request $request): array {
            if (app()->environment(['local', 'testing'])) {
                return [
                    Limit::perMinute(100000)
                        ->by('local|'.$this->fingerprint($request).'|'.($request->route('uuid') ?? 'global')),
                ];
            }

            return [
                Limit::perMinute((int) config('security.rate_limits.downloads_per_minute', 30))
                    ->by($this->fingerprint($request).'|'.($request->route('uuid') ?? 'global')),
            ];
        });

        RateLimiter::for('java-cases-create', function (Request $request): array {
            return [
                Limit::perMinute((int) config('security.rate_limits.java_cases_create_per_minute', 5))
                    ->by($this->fingerprint($request)),
            ];
        });

        RateLimiter::for('java-cases-write', function (Request $request): array {
            return [
                Limit::perMinute((int) config('security.rate_limits.java_cases_write_per_minute', 20))
                    ->by($this->fingerprint($request).'|'.($request->route('caseId') ?? 'global')),
            ];
        });

        RateLimiter::for('java-cases-read', function (Request $request): array {
            return [
                Limit::perMinute((int) config('security.rate_limits.java_cases_read_per_minute', 60))
                    ->by($this->fingerprint($request)),
            ];
        });
    }

    private function fingerprint(Request $request): string
    {
        $ip = $request->ip() ?? 'unknown';
        $ua = trim((string) $request->userAgent());

        if ($ua === '') {
            return $ip;
        }

        return $ip.'|'.hash('sha256', $ua);
    }
}
