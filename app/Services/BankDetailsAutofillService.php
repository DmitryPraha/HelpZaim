<?php

namespace App\Services;

use Illuminate\Http\UploadedFile;

class BankDetailsAutofillService
{
    public function __construct(
        private readonly JavaExtractionBridgeService $extractionBridge,
    ) {
    }

    /**
     * @return array{
     *     status:string,
     *     reason:?string,
     *     confidence:float,
     *     analysis_source:?string,
     *     page_count:int,
     *     detected_fields:list<string>,
     *     fields:array{
     *         bank_recipient:?string,
     *         bank_name:?string,
     *         bank_account:?string,
     *         bank_bik:?string,
     *         bank_inn:?string,
     *         bank_kpp:?string,
     *         bank_cor_account:?string
     *     }
     * }
     */
    public function extractFromUploadedFile(UploadedFile $file): array
    {
        $path = $file->getRealPath() ?: $file->getPathname();
        $result = $this->extractionBridge->extractFromAbsolutePath($path);

        if (($result['status'] ?? null) !== 'completed') {
            return [
                'status' => 'failed',
                'reason' => is_string($result['reason'] ?? null) && trim((string) $result['reason']) !== ''
                    ? trim((string) $result['reason'])
                    : 'Не удалось распознать скрин с реквизитами.',
                'confidence' => 0.0,
                'analysis_source' => is_string($result['analysis_source'] ?? null) ? $result['analysis_source'] : null,
                'page_count' => (int) ($result['page_count'] ?? 0),
                'detected_fields' => [],
                'fields' => $this->emptyFields(),
            ];
        }

        $text = is_string($result['extracted_text'] ?? null) ? $result['extracted_text'] : '';
        $fields = $this->parseFields($text);
        $detectedFields = array_keys(array_filter($fields, static fn (?string $value): bool => is_string($value) && trim($value) !== ''));
        $confidence = count($detectedFields) / max(1, count($fields));

        if ($detectedFields === []) {
            return [
                'status' => 'failed',
                'reason' => 'Не удалось уверенно извлечь банковские реквизиты. Попробуйте более чёткий скрин или заполните поля вручную.',
                'confidence' => 0.0,
                'analysis_source' => is_string($result['analysis_source'] ?? null) ? $result['analysis_source'] : null,
                'page_count' => (int) ($result['page_count'] ?? 0),
                'detected_fields' => [],
                'fields' => $fields,
            ];
        }

        return [
            'status' => 'completed',
            'reason' => null,
            'confidence' => round($confidence, 4),
            'analysis_source' => is_string($result['analysis_source'] ?? null) ? $result['analysis_source'] : null,
            'page_count' => (int) ($result['page_count'] ?? 0),
            'detected_fields' => array_values($detectedFields),
            'fields' => $fields,
        ];
    }

    /**
     * @return array{
     *     bank_recipient:?string,
     *     bank_name:?string,
     *     bank_account:?string,
     *     bank_bik:?string,
     *     bank_inn:?string,
     *     bank_kpp:?string,
     *     bank_cor_account:?string
     * }
     */
    public function extractFromText(string $text): array
    {
        return $this->parseFields($text);
    }

    /**
     * @return array{
     *     bank_recipient:?string,
     *     bank_name:?string,
     *     bank_account:?string,
     *     bank_bik:?string,
     *     bank_inn:?string,
     *     bank_kpp:?string,
     *     bank_cor_account:?string
     * }
     */
    private function parseFields(string $text): array
    {
        $normalizedText = $this->normalizeText($text);
        $lines = $this->extractLines($normalizedText);

        $fields = [
            'bank_recipient' => $this->extractNamedValue($lines, [
                '^получатель\s+платежа\b',
                '^получатель\b',
                '^фио\s+владельца\s+сч[её]та\b',
                '^владелец\s+сч[её]та\b',
                '^полное\s+имя\s+получателя\b',
            ], 6, 120),
            'bank_name' => $this->extractNamedValue($lines, [
                '^наименование\s+банка\s+получателя\b',
                '^банк[-\s]+получател(?:ь|я)\b',
                '^банк\s+получателя\b',
                '^наименование\s+банка\b',
            ], 4, 160),
            'bank_account' => $this->extractNumericValue($lines, [
                '^расч[её]тн(?:ый|ого)\s+сч[её]т\b',
                '^сч[её]т\s+получателя\b',
                '^номер\s+сч[её]та\b',
                '^лицевой\s+сч[её]т\b',
            ], 20),
            'bank_bik' => $this->extractNumericValue($lines, [
                '^бик(?:\s+банка)?\b',
            ], 9),
            'bank_inn' => $this->extractNumericValue($lines, [
                '^инн(?:\s+при\s+необходимости)?(?:\s+банка)?\b',
            ], 10),
            'bank_kpp' => $this->extractNumericValue($lines, [
                '^кпп(?:\s+при\s+необходимости)?(?:\s+банка)?\b',
            ], 9),
            'bank_cor_account' => $this->extractNumericValue($lines, [
                '^корреспондентск(?:ий|ого)\s+сч[её]т\b',
                '^корр?\.?\s*сч[её]т\b',
                '^к\/с\b',
            ], 20),
        ];

        $fields['bank_name'] = $this->normalizeBankName($fields['bank_name']);

        if ($fields['bank_recipient'] === null) {
            $fields['bank_recipient'] = $this->extractRecipientFromPaymentPurpose($normalizedText, $lines);
        }

        $fields['bank_recipient'] = $this->normalizeBankRecipient($fields['bank_recipient']);

        if ($fields['bank_bik'] === null) {
            $fields['bank_bik'] = $this->fallbackNumericValue(
                $normalizedText,
                9,
                array_values(array_filter([
                    $fields['bank_inn'],
                    $fields['bank_kpp'],
                ], static fn (?string $value): bool => is_string($value) && $value !== ''))
            );
        }

        if ($fields['bank_inn'] === null) {
            $fields['bank_inn'] = $this->fallbackNumericValue(
                $normalizedText,
                10,
                array_values(array_filter([
                    $fields['bank_bik'],
                    $fields['bank_kpp'],
                    $fields['bank_account'],
                    $fields['bank_cor_account'],
                ], static fn (?string $value): bool => is_string($value) && $value !== ''))
            );
        }

        return $fields;
    }

    /**
     * @param  list<string>  $lines
     * @param  list<string>  $labelPatterns
     */
    private function extractNamedValue(array $lines, array $labelPatterns, int $minLength = 4, int $maxLength = 160): ?string
    {
        foreach ($lines as $index => $line) {
            if (! $this->matchesAny($line, $labelPatterns)) {
                continue;
            }

            foreach ($this->candidateLineValues($lines, $index, $labelPatterns) as $candidate) {
                $value = $this->sanitizeNamedValue($candidate);

                if ($value === null) {
                    continue;
                }

                $length = mb_strlen($value);
                if ($length < $minLength || $length > $maxLength) {
                    continue;
                }

                if ($this->looksLikeLabelLine($value)) {
                    continue;
                }

                return $value;
            }
        }

        return null;
    }

    /**
     * @param  list<string>  $lines
     * @param  list<string>  $labelPatterns
     */
    private function extractNumericValue(array $lines, array $labelPatterns, int $digits): ?string
    {
        foreach ($lines as $index => $line) {
            if (! $this->matchesAny($line, $labelPatterns)) {
                continue;
            }

            foreach ($this->candidateLineValues($lines, $index, $labelPatterns) as $candidate) {
                $value = $this->extractDigits($candidate, $digits);
                if ($value !== null) {
                    return $value;
                }
            }
        }

        return null;
    }

    /**
     * @param  list<string>  $lines
     * @param  list<string>  $labelPatterns
     * @return list<string>
     */
    private function candidateLineValues(array $lines, int $index, array $labelPatterns): array
    {
        $result = [];
        $line = $lines[$index] ?? '';

        $tail = $this->stripLabelPrefix($line, $labelPatterns);
        if ($tail !== '') {
            $result[] = $tail;
        }

        for ($offset = 1; $offset <= 2; $offset++) {
            $candidate = $lines[$index + $offset] ?? null;
            if (! is_string($candidate) || trim($candidate) === '') {
                continue;
            }

            if ($this->looksLikeLabelLine($candidate)) {
                break;
            }

            $result[] = $candidate;
        }

        return $result;
    }

    /**
     * @param  list<string>  $patterns
     */
    private function stripLabelPrefix(string $line, array $patterns): string
    {
        $normalizedLine = $this->normalizeLabelText($line);

        foreach ($patterns as $pattern) {
            $result = preg_replace('/^.*?(?:'.$pattern.')\s*[:\-]?\s*/iu', '', $normalizedLine, 1);
            if (is_string($result) && $result !== $normalizedLine) {
                $prefixLength = mb_strlen($normalizedLine) - mb_strlen($result);
                $originalTail = trim(mb_substr($line, $prefixLength));

                return $originalTail !== '' ? $originalTail : trim($result);
            }
        }

        return '';
    }

    /**
     * @param  list<string>  $patterns
     */
    private function matchesAny(string $line, array $patterns): bool
    {
        $line = $this->normalizeLabelText($line);

        foreach ($patterns as $pattern) {
            if (preg_match('/'.$pattern.'/iu', $line) === 1) {
                return true;
            }
        }

        return false;
    }

    private function looksLikeLabelLine(string $line): bool
    {
        return preg_match('/^(получатель(?:\s+платежа)?|фио\s+владельца\s+сч[её]та|владелец\s+сч[её]та|полное\s+имя\s+получателя|наименование\s+банка(?:\s+получателя)?|банк[-\s]+получател(?:ь|я)|банк\s+получателя|расч[её]тн(?:ый|ого)\s+сч[её]т|сч[её]т\s+получателя|номер\s+сч[её]та|лицевой\s+сч[её]т|бик(?:\s+банка)?|инн(?:\s+при\s+необходимости)?(?:\s+банка)?|кпп(?:\s+при\s+необходимости)?(?:\s+банка)?|корреспондентск(?:ий|ого)\s+сч[её]т|корр?\.?\s*сч[её]т|к\/с)\s*[:\-]?$/iu', trim($this->normalizeLabelText($line))) === 1;
    }

    private function sanitizeNamedValue(string $value): ?string
    {
        $value = preg_replace('/\s+/u', ' ', trim($value)) ?? trim($value);
        $value = trim($value, " \t\n\r\0\x0B:;-");

        if ($value === '' || preg_match('/^\d+$/', $value) === 1) {
            return null;
        }

        return $value;
    }

    private function normalizeBankName(?string $value): ?string
    {
        if (! is_string($value) || trim($value) === '') {
            return null;
        }

        $normalized = trim($value);
        $normalized = preg_replace('/^A[O0]\b/u', 'АО', $normalized) ?? $normalized;
        $normalized = preg_replace('/\bT[\-\s]?BANK\b/iu', 'Т-Банк', $normalized) ?? $normalized;
        $normalized = preg_replace('/\bTANK\b/iu', 'Т-Банк', $normalized) ?? $normalized;
        $normalized = preg_replace('/\bTBANK\b/iu', 'Т-Банк', $normalized) ?? $normalized;

        return trim($normalized);
    }

    private function normalizeBankRecipient(?string $value): ?string
    {
        if (! is_string($value) || trim($value) === '') {
            return null;
        }

        $normalized = preg_replace('/\s+/u', ' ', trim($value)) ?? trim($value);
        $lower = mb_strtolower($normalized, 'UTF-8');

        if (preg_match('/\b(ооо|ао|пао|ип|банк|мкк|мфк|общество\s+с\s+ограниченной\s+ответственностью|акционерное\s+общество)\b/u', $lower) === 1) {
            return null;
        }

        if (preg_match('/\b(фамилия|имя|отчество|получатель|владелец\s+сч[её]та)\b/u', $lower) === 1) {
            return null;
        }

        if (preg_match('/\d/u', $normalized) === 1) {
            return null;
        }

        return mb_strlen($normalized, 'UTF-8') >= 6 ? $normalized : null;
    }

    private function extractDigits(string $value, int $digits): ?string
    {
        $normalized = strtr(mb_strtoupper($value, 'UTF-8'), [
            'О' => '0',
            'O' => '0',
            'Q' => '0',
            'D' => '0',
            'I' => '1',
            'L' => '1',
            '|' => '1',
        ]);

        $normalized = preg_replace('/[^\d]+/u', '', $normalized) ?? '';

        return strlen($normalized) === $digits ? $normalized : null;
    }

    /**
     * @param  list<string>  $lines
     */
    private function extractRecipientFromPaymentPurpose(string $text, array $lines): ?string
    {
        if (preg_match('/перевод\s+средств\s+по\s+договору\s*№?\s*[\d\s]+\s+(.+?)\s+ндс\s+не\s+облагается/iu', $text, $matches) === 1) {
            $candidate = $this->sanitizeNamedValue((string) ($matches[1] ?? ''));
            if ($candidate !== null) {
                return $candidate;
            }
        }

        foreach ($lines as $line) {
            if (preg_match('/^([А-ЯЁA-Z][А-ЯЁA-Zа-яёa-z]+(?:\s+[А-ЯЁA-Z][А-ЯЁA-Zа-яёa-z]+){1,3})$/u', trim($line), $matches) === 1) {
                $candidate = $this->sanitizeNamedValue((string) ($matches[1] ?? ''));
                if ($candidate === null) {
                    continue;
                }

                if (preg_match('/банк|филиал|пао|ао|ооо|инн|кпп|бик/iu', $candidate) === 1) {
                    continue;
                }

                return $candidate;
            }
        }

        return null;
    }

    /**
     * @param  list<string>  $exclude
     */
    private function fallbackNumericValue(string $text, int $digits, array $exclude = []): ?string
    {
        $normalized = strtr(mb_strtoupper($text, 'UTF-8'), [
            'О' => '0',
            'O' => '0',
            'Q' => '0',
            'D' => '0',
            'I' => '1',
            'L' => '1',
            '|' => '1',
        ]);

        preg_match_all('/(?<!\d)(?:[\d ]{'.$digits.','.($digits * 3).'})/u', $normalized, $matches);
        $candidates = $matches[0] ?? [];

        foreach ($candidates as $candidate) {
            $value = $this->extractDigits((string) $candidate, $digits);
            if ($value === null) {
                continue;
            }

            if (in_array($value, $exclude, true)) {
                continue;
            }

            return $value;
        }

        return null;
    }

    /**
     * @return list<string>
     */
    private function extractLines(string $text): array
    {
        $lines = preg_split('/\R/u', $text) ?: [];

        return array_values(array_filter(array_map(static function (string $line): string {
            $line = preg_replace('/\s+/u', ' ', trim($line)) ?? trim($line);

            return $line;
        }, $lines), static fn (string $line): bool => $line !== ''));
    }

    private function normalizeText(string $text): string
    {
        $text = str_replace(["\r\n", "\r"], "\n", $text);
        $text = preg_replace('/[ \t]+/u', ' ', $text) ?? $text;
        $text = preg_replace('/\n{2,}/u', "\n", $text) ?? $text;

        return trim($text);
    }

    private function normalizeLabelText(string $text): string
    {
        $upper = mb_strtoupper($text, 'UTF-8');
        $normalized = strtr($upper, [
            'A' => 'А',
            'B' => 'В',
            'C' => 'С',
            'E' => 'Е',
            'H' => 'Н',
            'K' => 'К',
            'M' => 'М',
            'O' => 'О',
            'P' => 'Р',
            'T' => 'Т',
            'X' => 'Х',
            'Y' => 'У',
        ]);

        return mb_strtolower($normalized, 'UTF-8');
    }

    /**
     * @return array{
     *     bank_recipient:?string,
     *     bank_name:?string,
     *     bank_account:?string,
     *     bank_bik:?string,
     *     bank_inn:?string,
     *     bank_kpp:?string,
     *     bank_cor_account:?string
     * }
     */
    private function emptyFields(): array
    {
        return [
            'bank_recipient' => null,
            'bank_name' => null,
            'bank_account' => null,
            'bank_bik' => null,
            'bank_inn' => null,
            'bank_kpp' => null,
            'bank_cor_account' => null,
        ];
    }
}
