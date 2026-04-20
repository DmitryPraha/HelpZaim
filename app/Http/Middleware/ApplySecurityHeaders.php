<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class ApplySecurityHeaders
{
    public function handle(Request $request, Closure $next): Response
    {
        /** @var Response $response */
        $response = $next($request);

        $this->setIfMissing($response, 'X-Frame-Options', (string) config('security.headers.x_frame_options', 'DENY'));
        $this->setIfMissing($response, 'X-Content-Type-Options', (string) config('security.headers.x_content_type_options', 'nosniff'));
        $this->setIfMissing($response, 'X-Permitted-Cross-Domain-Policies', 'none');
        $this->setIfMissing($response, 'Cross-Origin-Opener-Policy', (string) config('security.headers.cross_origin_opener_policy', 'same-origin'));
        $this->setIfMissing($response, 'Cross-Origin-Resource-Policy', (string) config('security.headers.cross_origin_resource_policy', 'same-origin'));
        $this->setIfMissing($response, 'Permissions-Policy', (string) config('security.headers.permissions_policy', 'camera=(), microphone=(), geolocation=(), payment=()'));
        $this->setIfMissing($response, 'Referrer-Policy', (string) config('security.headers.referrer_policy', 'strict-origin-when-cross-origin'));

        $contentType = strtolower((string) $response->headers->get('Content-Type', ''));
        if (str_contains($contentType, 'text/html')) {
            $csp = (string) config('security.headers.content_security_policy');
            if (! $request->isSecure()) {
                $csp = $this->removeCspDirective($csp, 'upgrade-insecure-requests');
            }
            if ($this->shouldAppendTurnstileCspSources()) {
                $csp = $this->appendCspSource($csp, 'script-src', 'https://challenges.cloudflare.com');
                $csp = $this->appendCspSource($csp, 'frame-src', 'https://challenges.cloudflare.com');
                $csp = $this->appendCspSource($csp, 'connect-src', 'https://challenges.cloudflare.com');
            }
            $this->setIfMissing($response, 'Content-Security-Policy', $csp);
        }

        if ($request->isSecure() && (bool) config('security.headers.hsts.enabled', true)) {
            $hsts = 'max-age='.(int) config('security.headers.hsts.max_age', 31536000);
            if ((bool) config('security.headers.hsts.include_subdomains', true)) {
                $hsts .= '; includeSubDomains';
            }
            if ((bool) config('security.headers.hsts.preload', false)) {
                $hsts .= '; preload';
            }

            $this->setIfMissing($response, 'Strict-Transport-Security', $hsts);
        }

        return $response;
    }

    private function setIfMissing(Response $response, string $header, string $value): void
    {
        if ($value === '') {
            return;
        }

        if (! $response->headers->has($header)) {
            $response->headers->set($header, $value);
        }
    }

    private function shouldAppendTurnstileCspSources(): bool
    {
        if (! (bool) config('security.anti_abuse.progressive_trust.apply_to_guests', false)) {
            return false;
        }

        if (! (bool) config(
            'security.anti_abuse.progressive_trust.captcha_required_for_new_visitors',
            config('security.anti_abuse.progressive_trust.captcha_required_for_new_users', false)
        )) {
            return false;
        }

        if ((string) config('security.anti_abuse.captcha.provider', 'turnstile') !== 'turnstile') {
            return false;
        }

        return trim((string) config('security.anti_abuse.captcha.turnstile.site_key', '')) !== '';
    }

    private function appendCspSource(string $csp, string $directive, string $source): string
    {
        $parts = array_values(array_filter(array_map('trim', explode(';', $csp))));
        $index = null;

        foreach ($parts as $key => $part) {
            if (str_starts_with($part, $directive.' ')) {
                $index = $key;
                break;
            }
        }

        if ($index === null) {
            $parts[] = $directive.' '.$source;

            return implode('; ', $parts);
        }

        $tokens = preg_split('/\s+/', $parts[$index]) ?: [];
        if (! in_array($source, $tokens, true)) {
            $parts[$index] .= ' '.$source;
        }

        return implode('; ', $parts);
    }

    private function removeCspDirective(string $csp, string $directive): string
    {
        $parts = array_values(array_filter(array_map('trim', explode(';', $csp))));
        $result = [];

        foreach ($parts as $part) {
            if ($part === '' || str_starts_with($part, $directive.' ') || $part === $directive) {
                continue;
            }

            $result[] = $part;
        }

        return implode('; ', $result);
    }
}
