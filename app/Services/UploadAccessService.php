<?php

namespace App\Services;

use App\Models\Upload;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

class UploadAccessService
{
    public function issueToken(Upload $upload): string
    {
        $token = Str::random(48);

        $upload->forceFill([
            'access_token_hash' => $this->hash($token),
            'access_token_issued_at' => now(),
        ])->save();

        return $token;
    }

    public function verify(Upload $upload, ?string $token): bool
    {
        if (
            ! is_string($token)
            || $token === ''
            || ! is_string($upload->access_token_hash)
            || $upload->access_token_hash === ''
            || $this->isExpired($upload)
        ) {
            return false;
        }

        return hash_equals($upload->access_token_hash, $this->hash($token));
    }

    public function currentToken(Request $request, string $uuid): ?string
    {
        $queryToken = $request->query('access');

        if (is_string($queryToken) && $queryToken !== '') {
            return $queryToken;
        }

        $inputToken = $request->input('access');

        if (is_string($inputToken) && $inputToken !== '') {
            return $inputToken;
        }

        $sessionToken = $request->session()->get($this->sessionKey($uuid));

        return is_string($sessionToken) && $sessionToken !== '' ? $sessionToken : null;
    }

    public function remember(Request $request, string $uuid, string $token): void
    {
        $request->session()->put($this->sessionKey($uuid), $token);
    }

    public function forget(Request $request, string $uuid): void
    {
        $request->session()->forget($this->sessionKey($uuid));
    }

    public function isExpired(Upload $upload): bool
    {
        $issuedAt = $upload->access_token_issued_at;

        if (! $issuedAt instanceof Carbon) {
            return false;
        }

        return $issuedAt->lte(now()->subMinutes($this->ttlMinutes()));
    }

    public function needsRotation(Upload $upload): bool
    {
        $issuedAt = $upload->access_token_issued_at;

        if (! $issuedAt instanceof Carbon) {
            return true;
        }

        return $issuedAt->lte(now()->subMinutes($this->rotationMinutes()));
    }

    public function sessionKey(string $uuid): string
    {
        return 'upload_access.'.$uuid;
    }

    private function ttlMinutes(): int
    {
        return max(5, (int) config('security.upload_access.ttl_minutes', 720));
    }

    private function rotationMinutes(): int
    {
        $configured = max(1, (int) config('security.upload_access.rotate_after_minutes', 180));

        return min($configured, max(1, $this->ttlMinutes() - 1));
    }

    private function hash(string $token): string
    {
        return hash('sha256', $token);
    }
}
