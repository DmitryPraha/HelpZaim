<?php

namespace App\Casts;

use Illuminate\Contracts\Database\Eloquent\CastsAttributes;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Crypt;
use JsonException;

class EncryptedNullableJson implements CastsAttributes
{
    /**
     * @return array<string, mixed>|null
     */
    public function get(Model $model, string $key, mixed $value, array $attributes): ?array
    {
        if ($value === null || $value === '') {
            return null;
        }

        $jsonPayload = is_string($value) ? $value : json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        if (! is_string($jsonPayload) || $jsonPayload === '') {
            return null;
        }

        try {
            $decodedEnvelope = json_decode($jsonPayload, true, 512, JSON_THROW_ON_ERROR);

            if (is_string($decodedEnvelope)) {
                $decrypted = Crypt::decryptString($decodedEnvelope);
                $decoded = json_decode($decrypted, true, 512, JSON_THROW_ON_ERROR);

                return is_array($decoded) ? $decoded : null;
            }
        } catch (DecryptException|JsonException) {
            //
        }

        try {
            $decoded = json_decode($jsonPayload, true, 512, JSON_THROW_ON_ERROR);

            return is_array($decoded) ? $decoded : null;
        } catch (JsonException) {
            return null;
        }
    }

    public function set(Model $model, string $key, mixed $value, array $attributes): ?string
    {
        if ($value === null) {
            return null;
        }

        $json = json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
        $encrypted = Crypt::encryptString($json);

        return json_encode($encrypted, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
    }
}
