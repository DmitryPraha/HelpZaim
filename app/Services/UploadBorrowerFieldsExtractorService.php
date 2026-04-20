<?php

namespace App\Services;

class UploadBorrowerFieldsExtractorService
{
    /**
     * @return array{
     *     name:?string,
     *     passport:?string,
     *     address:?string,
     *     document_series:?string,
     *     document_number:?string,
     *     document_issued_at:?string,
     *     document_issued_by:?string
     * }
     */
    public function extract(?string $text): array
    {
        if (! is_string($text) || trim($text) === '') {
            return $this->emptyResult();
        }

        $normalized = preg_replace('/\s+/u', ' ', $text) ?? $text;
        [$passportSeries, $passportNumber, $passport] = $this->extractPassport($normalized);

        return [
            'name' => $this->extractBorrowerName($normalized),
            'passport' => $passport,
            'address' => $this->extractBorrowerAddress($text),
            'document_series' => $passportSeries,
            'document_number' => $passportNumber,
            'document_issued_at' => $this->extractBorrowerDocumentIssuedAt($text),
            'document_issued_by' => $this->extractBorrowerDocumentIssuedBy($text),
        ];
    }

    /**
     * @return array{
     *     name:?string,
     *     passport:?string,
     *     address:?string,
     *     document_series:?string,
     *     document_number:?string,
     *     document_issued_at:?string,
     *     document_issued_by:?string
     * }
     */
    private function emptyResult(): array
    {
        return [
            'name' => null,
            'passport' => null,
            'address' => null,
            'document_series' => null,
            'document_number' => null,
            'document_issued_at' => null,
            'document_issued_by' => null,
        ];
    }

    private function extractBorrowerName(string $normalizedText): ?string
    {
        $namePattern = '([А-ЯЁ][А-ЯЁа-яё-]+(?:\s+[А-ЯЁ][А-ЯЁа-яё-]+){1,2})';
        $patterns = [
            '/Ф\.?\s*И\.?\s*О\.?\s*[:\-]?\s*'.$namePattern.'/iu',
            '/ФИО\s+(?:заемщика|заёмщика|заявителя|клиента)\s*[:\-]?\s*'.$namePattern.'/u',
            '/ФИО\s*[:\-]?\s*'.$namePattern.'/u',
            '/(?:Заемщик|Заёмщик|Заявитель|Клиент)\s*[:\-]?\s*'.$namePattern.'/u',
            '/(?:Настоящим\s+)?я,\s*'.$namePattern.'(?:\s*,|\s+\d{2}\.\d{2}\.\d{4}|\s+подтверждаю|\s+паспорт|\s+именуем)/iu',
            '/Я,\s*'.$namePattern.'\s*,\s*(?:паспорт|дата рождения|зарегистрирован|именуем)/u',
            '/граждан(?:ин|ка)\s+РФ\s+'.$namePattern.'/u',
        ];

        foreach ($patterns as $pattern) {
            if (preg_match($pattern, $normalizedText, $matches) !== 1) {
                continue;
            }

            $candidate = $this->normalizeBorrowerName($matches[1] ?? null);
            if ($candidate !== null) {
                return $candidate;
            }
        }

        return null;
    }

    /**
     * @return array{0:?string,1:?string,2:?string}
     */
    private function extractPassport(string $normalizedText): array
    {
        $passportSeries = null;
        $passportNumber = null;
        $passport = null;
        $passportPatterns = [
            '/паспорт(?:\s+гражданина\s+рф)?\s*(?:серия)?\s*(\d{2}\s?\d{2})\s*(?:№|номер)?\s*(\d{6})/iu',
            '/серия\s*(\d{2}\s?\d{2})\s*(?:№|номер)?\s*(\d{6})/iu',
            '/паспорт\s*[:\-]?\s*(\d{2}\s?\d{2}\s?\d{6})/iu',
            '/паспорт(?:\s+гражданина\s+российской\s+федерации)?\s*(?:№|номер)?\s*(\d{10})/iu',
        ];

        foreach ($passportPatterns as $pattern) {
            if (preg_match($pattern, $normalizedText, $matches) !== 1) {
                continue;
            }

            if (isset($matches[2])) {
                $passportSeries = preg_replace('/\D+/u', '', (string) $matches[1]) ?: null;
                $passportNumber = preg_replace('/\D+/u', '', (string) $matches[2]) ?: null;
            } else {
                $digits = preg_replace('/\D+/u', '', (string) $matches[1]) ?: '';
                if (mb_strlen($digits) === 10) {
                    $passportSeries = mb_substr($digits, 0, 4);
                    $passportNumber = mb_substr($digits, 4);
                }
            }

            if ($passportSeries !== null && $passportNumber !== null) {
                $passport = $passportSeries.' '.$passportNumber;
                break;
            }
        }

        return [$passportSeries, $passportNumber, $passport];
    }

    private function extractBorrowerAddress(string $text): ?string
    {
        $patterns = [
            '/(?:адрес\s+регистрации|адрес\s+проживания|адрес\s+места\s+пребывания|адрес\s+места\s+жительства)\s*[:\-]?\s*(.+?)(?=(?:\n|\r|документ|паспорт|e-?mail|email|телефон|фио|дата\s+рождения|клиент|подпись|$))/isu',
            '/зарегистрирован(?:а|ы|ный|ная|)\s+по\s+адресу(?:\s*\(.*?\))?\s*[:\-]?\s*(.+?)(?=(?:именуем|выражает|договор|кредитор|асп\s+заемщика|паспорт|дата\s+рождения|подпись|$))/isu',
            '/(?:адрес\s+регистрации|адрес\s+места\s+жительства|адрес)\s*[:\-]?\s*([^.;\n]{12,220})/iu',
            '/место\s+жительства\s*[:\-]?\s*([^.;\n]{12,220})/iu',
        ];

        foreach ($patterns as $pattern) {
            if (preg_match($pattern, $text, $matches) !== 1) {
                continue;
            }

            $candidate = trim(preg_replace('/\s+/u', ' ', (string) ($matches[1] ?? '')) ?? (string) ($matches[1] ?? ''));
            $candidate = preg_replace('/\s+(?:телефон|e-?mail|email|паспорт|именуем|выражает|кредитор|подпись|дата\s+рождения)\b.*$/iu', '', $candidate) ?? $candidate;
            $candidate = trim($candidate, " \t\n\r\0\x0B,.;:-");

            if (str_contains(mb_strtolower($candidate, 'UTF-8'), 'http')) {
                continue;
            }

            if ($candidate !== '' && mb_strlen($candidate) >= 10) {
                return $candidate;
            }
        }

        return null;
    }

    private function extractBorrowerDocumentIssuedAt(string $text): ?string
    {
        $patterns = [
            '/паспорт.{0,80}?выдан\s*[:\s]+(\d{2}[.\-\/]\d{2}[.\-\/]\d{4})/isu',
            '/паспорт.{0,220}?дата\s+выдачи\s*[:\s]+(\d{2}[.\-\/]\d{2}[.\-\/]\d{4})/isu',
            '/документ.{0,220}?удостоверяющ(?:ий|его)\s+личность.{0,220}?дата\s+выдачи\s*[:\s]+(\d{2}[.\-\/]\d{2}[.\-\/]\d{4})/isu',
            '/дата\s+выдачи\s*[:\s]+(\d{2}[.\-\/]\d{2}[.\-\/]\d{4})/iu',
        ];

        foreach ($patterns as $pattern) {
            if (preg_match($pattern, $text, $matches) !== 1) {
                continue;
            }

            $normalized = $this->normalizeDate($matches[1] ?? null);
            if ($normalized !== null) {
                return $normalized;
            }
        }

        return null;
    }

    private function extractBorrowerDocumentIssuedBy(string $text): ?string
    {
        $patterns = [
            '/паспорт\s*№?\s*\d{10}\s*выдан\s*[:\s]+\d{2}[.\-\/]\d{2}[.\-\/]\d{4}\s*,?\s*(.+?)(?=(?:адрес|дата\s+рождения|клиент|$))/isu',
            '/паспорт\s+гражданина\s+российской\s+федерации\s+\d{10}(?:,\s*код\s+подразделения\s*\d+)?\s*,?\s*выдан\s+(.+?)(?=(?:,\s*дата\s+выдачи|,\s*зарегистрирован|$))/isu',
            '/дата\s+выдачи\s*[:\s]+\d{2}[.\-\/]\d{2}[.\-\/]\d{4}\s*(?:г\.?)?\s*,?\s*выдан[:\s]+(.+?)(?=(?:код\s+подразделения|дата\s+окончания|адрес|телефон|e-?mail|email|$))/isu',
            '/кем\s+выдан\s*[:\s]+(.+?)(?=(?:код\s+подразделения|дата\s+окончания|адрес|телефон|e-?mail|email|$))/isu',
            '/выдан[:\s]+(.+?)(?=(?:код\s+подразделения|дата\s+окончания|адрес|телефон|e-?mail|email|$))/isu',
        ];

        foreach ($patterns as $pattern) {
            if (preg_match($pattern, $text, $matches) !== 1) {
                continue;
            }

            $value = $this->cleanupIssuedBy($matches[1] ?? null);
            if ($value !== null) {
                return $value;
            }
        }

        return null;
    }

    private function normalizeBorrowerName(mixed $value): ?string
    {
        if (! is_string($value)) {
            return null;
        }

        $candidate = trim(preg_replace('/\s+/u', ' ', $value) ?? $value);
        if ($candidate === '') {
            return null;
        }

        $parts = array_values(array_filter(explode(' ', $candidate), static fn (string $part): bool => $part !== ''));
        if (count($parts) < 2 || count($parts) > 3) {
            return null;
        }

        $normalizedParts = [];
        foreach ($parts as $part) {
            if (preg_match('/^[А-ЯЁа-яё-]+$/u', $part) !== 1) {
                return null;
            }

            $lower = mb_strtolower($part);
            $normalizedParts[] = mb_strtoupper(mb_substr($lower, 0, 1)).mb_substr($lower, 1);
        }

        return implode(' ', $normalizedParts);
    }

    private function normalizeDate(mixed $value): ?string
    {
        if (! is_string($value) || trim($value) === '') {
            return null;
        }

        $candidate = str_replace(['-', '/'], '.', trim($value));

        if (preg_match('/^\d{2}\.\d{2}\.\d{4}$/', $candidate) !== 1) {
            return null;
        }

        return $candidate;
    }

    private function cleanupIssuedBy(mixed $value): ?string
    {
        if (! is_string($value)) {
            return null;
        }

        $issuedBy = trim(preg_replace('/\s+/u', ' ', $value) ?? $value);
        $issuedBy = preg_replace('/^\d{2}[.\-\/]\d{2}[.\-\/]\d{4}\s*,?\s*/u', '', $issuedBy) ?? $issuedBy;
        $issuedBy = preg_replace('/\s*,?\s*(?:дата\s+выдачи|зарегистрирован(?:ный|ная|)|именуем|адрес)\b.*$/iu', '', $issuedBy) ?? $issuedBy;
        $issuedBy = trim($issuedBy, " \t\n\r\0\x0B,.;:-");

        return $issuedBy !== '' && mb_strlen($issuedBy) >= 4 ? $issuedBy : null;
    }
}
