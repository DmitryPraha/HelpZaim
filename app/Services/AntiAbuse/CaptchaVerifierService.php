<?php

namespace App\Services\AntiAbuse;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Throwable;

class CaptchaVerifierService
{
    public function verify(Request $request): bool
    {
        $field = (string) config('security.anti_abuse.captcha.field', 'captcha_token');
        $token = trim((string) $request->input($field, ''));

        if ($token === '') {
            return false;
        }

        if (! (bool) config('security.anti_abuse.captcha.enabled', false)) {
            return true;
        }

        $provider = (string) config('security.anti_abuse.captcha.provider', 'turnstile');

        if ($provider !== 'turnstile') {
            return false;
        }

        $secret = trim((string) config('security.anti_abuse.captcha.turnstile.secret', ''));
        if ($secret === '') {
            return false;
        }

        try {
            $response = Http::asForm()
                ->timeout(max(2, (int) config('security.anti_abuse.captcha.timeout_seconds', 5)))
                ->post((string) config('security.anti_abuse.captcha.turnstile.verify_url', 'https://challenges.cloudflare.com/turnstile/v0/siteverify'), [
                    'secret' => $secret,
                    'response' => $token,
                    'remoteip' => $request->ip(),
                ]);

            if (! $response->successful()) {
                return (bool) config('security.anti_abuse.captcha.fail_open', false);
            }

            $decoded = $response->json();

            return is_array($decoded) && (bool) ($decoded['success'] ?? false);
        } catch (Throwable) {
            return (bool) config('security.anti_abuse.captcha.fail_open', false);
        }
    }
}
