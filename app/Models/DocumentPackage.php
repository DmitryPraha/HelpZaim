<?php

namespace App\Models;

use App\Casts\EncryptedNullableJson;
use App\Casts\EncryptedNullableString;
use Illuminate\Support\Carbon;
use Illuminate\Database\Eloquent\Model;

class DocumentPackage extends Model
{
    public const STATUS_PENDING = 'pending';
    public const STATUS_QUEUED = 'queued';
    public const STATUS_PROCESSING = 'processing';
    public const STATUS_READY = 'ready';
    public const STATUS_FAILED = 'failed';
    public const STATUS_NEEDS_REGENERATION = 'needs_regeneration';

    protected $fillable = [
        'status',
        'reason',
        'sender_payload',
        'sender_name',
        'sender_contacts',
        'sender_address',
        'sender_identity',
        'sender_postal_code',
        'sender_document_series',
        'sender_document_number',
        'sender_document_issued_at',
        'sender_document_issued_by',
        'recipient_override_type',
        'recipient_override_label',
        'recipient_override_channel',
        'recipient_override_directory_key',
        'template_key',
        'template_version',
        'render_payload',
        'review_confirmed_at',
        'prepared_at',
    ];

    protected $casts = [
        'sender_payload' => EncryptedNullableJson::class,
        'sender_name' => EncryptedNullableString::class,
        'sender_contacts' => EncryptedNullableString::class,
        'sender_address' => EncryptedNullableString::class,
        'sender_identity' => EncryptedNullableString::class,
        'sender_postal_code' => EncryptedNullableString::class,
        'sender_document_series' => EncryptedNullableString::class,
        'sender_document_number' => EncryptedNullableString::class,
        'sender_document_issued_by' => EncryptedNullableString::class,
        'recipient_override_label' => EncryptedNullableString::class,
        'recipient_override_channel' => EncryptedNullableString::class,
        'render_payload' => EncryptedNullableJson::class,
        'review_confirmed_at' => 'datetime',
        'prepared_at' => 'datetime',
        'sender_document_issued_at' => 'date',
    ];

    public function isActive(): bool
    {
        return in_array($this->status, [self::STATUS_QUEUED, self::STATUS_PROCESSING], true);
    }

    public function isReady(): bool
    {
        return $this->status === self::STATUS_READY;
    }

    public function senderPayload(): array
    {
        $payload = is_array($this->sender_payload) ? $this->sender_payload : [];
        $phone = $this->stringValue($payload['phone'] ?? null);
        $email = $this->stringValue($payload['email'] ?? null);
        $contacts = $this->stringValue($payload['contacts'] ?? null) ?? $this->stringValue($this->sender_contacts);

        if ($contacts === null) {
            $contacts = implode(', ', array_values(array_filter([$phone, $email], static fn (?string $value): bool => $value !== null && $value !== '')));
            $contacts = $contacts !== '' ? $contacts : null;
        }

        return [
            'name' => $this->stringValue($payload['name'] ?? null) ?? $this->stringValue($this->sender_name),
            'contacts' => $contacts,
            'phone' => $phone,
            'email' => $email,
            'passport' => $this->stringValue($payload['passport'] ?? null),
            'contract_number' => $this->stringValue($payload['contract_number'] ?? null),
            'contract_date' => $this->dateString($payload['contract_date'] ?? null),
            'refund_amount' => $this->stringValue($payload['refund_amount'] ?? null),
            'recipient_name' => $this->stringValue($payload['recipient_name'] ?? null),
            'recipient_email' => $this->stringValue($payload['recipient_email'] ?? null),
            'address' => $this->stringValue($payload['address'] ?? null) ?? $this->stringValue($this->sender_address),
            'identity' => $this->stringValue($payload['identity'] ?? null) ?? $this->stringValue($this->sender_identity),
            'postal_code' => $this->stringValue($payload['postal_code'] ?? null) ?? $this->stringValue($this->sender_postal_code),
            'document_series' => $this->stringValue($payload['document_series'] ?? null) ?? $this->stringValue($this->sender_document_series),
            'document_number' => $this->stringValue($payload['document_number'] ?? null) ?? $this->stringValue($this->sender_document_number),
            'document_issued_at' => $this->dateString($payload['document_issued_at'] ?? null) ?? $this->sender_document_issued_at?->format('Y-m-d'),
            'document_issued_by' => $this->stringValue($payload['document_issued_by'] ?? null) ?? $this->stringValue($this->sender_document_issued_by),
            'signature_png_base64' => $this->stringValue($payload['signature_png_base64'] ?? null),
            'passport_attachment' => is_array($payload['passport_attachment'] ?? null) ? $payload['passport_attachment'] : null,
            'bank_recipient' => $this->stringValue($payload['bank_recipient'] ?? null),
            'bank_name' => $this->stringValue($payload['bank_name'] ?? null),
            'bank_account' => $this->stringValue($payload['bank_account'] ?? null),
            'bank_bik' => $this->stringValue($payload['bank_bik'] ?? null),
            'bank_inn' => $this->stringValue($payload['bank_inn'] ?? null),
            'bank_kpp' => $this->stringValue($payload['bank_kpp'] ?? null),
            'bank_cor_account' => $this->stringValue($payload['bank_cor_account'] ?? null),
        ];
    }

    private function stringValue(mixed $value): ?string
    {
        return is_string($value) && trim($value) !== '' ? trim($value) : null;
    }

    private function dateString(mixed $value): ?string
    {
        if ($value instanceof Carbon) {
            return $value->format('Y-m-d');
        }

        return is_string($value) && trim($value) !== '' ? trim($value) : null;
    }
}
