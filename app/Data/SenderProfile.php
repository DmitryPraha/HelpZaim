<?php

namespace App\Data;

use App\Models\DocumentPackage;

class SenderProfile
{
    public function __construct(
        public readonly string $name,
        public readonly string $contacts,
        public readonly ?string $address,
        public readonly ?string $postalCode,
        public readonly ?string $identityLabel,
        public readonly ?string $documentSeries,
        public readonly ?string $documentNumber,
        public readonly ?string $documentIssuedAt,
        public readonly ?string $documentIssuedBy,
    ) {
    }

    public static function fromDocumentPackage(DocumentPackage $package): self
    {
        $sender = $package->senderPayload();

        return new self(
            name: $sender['name'] ?: '[ФИО заявителя]',
            contacts: $sender['contacts'] ?: '[телефон, e-mail]',
            address: self::stringOrNull($sender['address']),
            postalCode: self::stringOrNull($sender['postal_code']),
            identityLabel: self::stringOrNull($sender['identity']),
            documentSeries: self::stringOrNull($sender['document_series']),
            documentNumber: self::stringOrNull($sender['document_number']),
            documentIssuedAt: self::dateForDisplay($sender['document_issued_at']),
            documentIssuedBy: self::stringOrNull($sender['document_issued_by']),
        );
    }

    /**
     * @return array{
     *     name:string,
     *     contacts:string,
     *     address:?string,
     *     postal_code:?string,
     *     identity_label:?string,
     *     document_series:?string,
     *     document_number:?string,
     *     document_issued_at:?string,
     *     document_issued_by:?string,
     *     signature_block:list<string>
     * }
     */
    public function toArray(): array
    {
        return [
            'name' => $this->name,
            'contacts' => $this->contacts,
            'address' => $this->address,
            'postal_code' => $this->postalCode,
            'identity_label' => $this->identityLabel,
            'document_series' => $this->documentSeries,
            'document_number' => $this->documentNumber,
            'document_issued_at' => $this->documentIssuedAt,
            'document_issued_by' => $this->documentIssuedBy,
            'signature_block' => $this->signatureBlock(),
        ];
    }

    /**
     * @return list<string>
     */
    public function signatureBlock(): array
    {
        $lines = [
            'Подпись заявителя: ____________ / '.$this->name,
        ];

        if ($this->identityLabel !== null) {
            $lines[] = 'Документ: '.$this->identityLabel;
        }

        $documentIdentity = trim(
            implode(' ', array_filter([$this->documentSeries, $this->documentNumber], static fn (?string $value): bool => $value !== null && $value !== ''))
        );

        if ($documentIdentity !== '') {
            $lines[] = 'Серия и номер: '.$documentIdentity;
        }

        if ($this->documentIssuedAt !== null) {
            $lines[] = 'Дата выдачи: '.$this->documentIssuedAt;
        }

        if ($this->documentIssuedBy !== null) {
            $lines[] = 'Кем выдан: '.$this->documentIssuedBy;
        }

        if ($this->address !== null) {
            $address = $this->address;
            if ($this->postalCode !== null) {
                $address = $this->postalCode.', '.$address;
            }
            $lines[] = 'Адрес для ответа: '.$address;
        }

        return $lines;
    }

    private static function stringOrNull(?string $value): ?string
    {
        return is_string($value) && trim($value) !== '' ? trim($value) : null;
    }

    private static function dateForDisplay(?string $value): ?string
    {
        $normalized = self::stringOrNull($value);

        if ($normalized === null) {
            return null;
        }

        $timestamp = strtotime($normalized);

        return $timestamp === false ? $normalized : date('d.m.Y', $timestamp);
    }
}
