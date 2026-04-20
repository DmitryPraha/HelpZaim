<?php

namespace App\Services;

class UploadContractFactsExtractorService
{
    /**
     * @return array{
     *     company_name:?string,
     *     recipient_name:?string,
     *     contract_number:?string,
     *     contract_date:?string,
     *     refundable_amount:?string
     * }
     */
    public function extract(?string $text): array
    {
        if (! is_string($text) || trim($text) === '') {
            return $this->emptyResult();
        }

        return [
            'company_name' => $this->extractCompanyName($text),
            'recipient_name' => $this->extractCompanyName($text),
            'contract_number' => $this->extractContractNumber($text),
            'contract_date' => $this->extractContractDate($text),
            'refundable_amount' => $this->extractRefundableAmount($text),
        ];
    }

    /**
     * @return array{
     *     company_name:?string,
     *     recipient_name:?string,
     *     contract_number:?string,
     *     contract_date:?string,
     *     refundable_amount:?string
     * }
     */
    private function emptyResult(): array
    {
        return [
            'company_name' => null,
            'recipient_name' => null,
            'contract_number' => null,
            'contract_date' => null,
            'refundable_amount' => null,
        ];
    }

    private function extractCompanyName(string $text): ?string
    {
        $patterns = [
            '/\b(ООО\s+М[КФ]К\s+«[^»]+»)/u',
            '/\b(ООО\s+М[КФ]К\s+"[^"]+")/u',
            '/\b(ООО\s+«[^»]+»)/u',
            '/\b(АО\s+«[^»]+»)/u',
            '/\b(ПАО\s+«[^»]+»)/u',
            '/Кредитор[^.\n]{0,160}?(ООО\s+М[КФ]К\s+«[^»]+»|ООО\s+«[^»]+»|АО\s+«[^»]+»|ПАО\s+«[^»]+»)/iu',
            '/выражает\s+(ООО\s+М[КФ]К\s+«[^»]+»|ООО\s+«[^»]+»|АО\s+«[^»]+»|ПАО\s+«[^»]+»)\s*\(/iu',
            '/(Обществ(?:о|ом)\s+с\s+ограниченной\s+ответственностью\s+Микрокредитная\s+компания\s+«[^»]+»)/iu',
            '/(Обществ(?:о|ом)\s+с\s+ограниченной\s+ответственностью\s+Микрофинансовая\s+компания\s+«[^»]+»)/iu',
            '/(Акционерное\s+общество\s+"[^"]+")/iu',
            '/(Акционерное\s+общество\s+«[^»]+»)/iu',
        ];

        $candidates = [];

        foreach ($patterns as $pattern) {
            if (preg_match_all($pattern, $text, $matches, PREG_SET_ORDER | PREG_OFFSET_CAPTURE) < 1) {
                continue;
            }

            foreach ($matches as $match) {
                $raw = (string) (($match[1][0] ?? '') ?: '');
                $offset = (int) (($match[0][1] ?? 0));
                $candidate = $this->normalizeCompanyName($raw);
                if ($candidate === null) {
                    continue;
                }

                $context = mb_strtolower((string) mb_strcut($text, max(0, $offset - 160), 320, 'UTF-8'), 'UTF-8');
                $score = 0;

                if (preg_match('/кредитор|займодавец|заимодавец|выражает|индивидуальн|договор(?:а)?\s+займа|потребительского\s+займа/u', $context) === 1) {
                    $score += 10;
                }

                if (preg_match('/\bмкк\b|\bмфк\b|микрокредитн|микрофинансов/u', mb_strtolower($candidate, 'UTF-8')) === 1) {
                    $score += 16;
                }

                if (preg_match('/индивидуальн|потребительского\s+микрозайма|лимитом\s+кредитования|полная\s+стоимость/u', $context) === 1) {
                    $score += 10;
                }

                if (preg_match('/страховщик|страхован|страхования|полис|сертификат|исполнитель/u', $context) === 1
                    && preg_match('/кредитор|займодавец|заимодавец|займа/u', $context) !== 1) {
                    $score -= 10;
                }

                $candidates[] = [
                    'value' => $candidate,
                    'score' => $score,
                    'offset' => $offset,
                ];
            }
        }

        if ($candidates === []) {
            return null;
        }

        usort($candidates, static function (array $left, array $right): int {
            return [$right['score'] ?? 0, $left['offset'] ?? PHP_INT_MAX]
                <=> [$left['score'] ?? 0, $right['offset'] ?? PHP_INT_MAX];
        });

        return (string) ($candidates[0]['value'] ?? null);
    }

    private function extractContractNumber(string $text): ?string
    {
        $candidates = [];
        $familyCounts = [];
        $patterns = [
            '/индивидуальные\s+условия[\s\S]{0,220}?(?:№|#|N)\s*([A-ZА-Я0-9\-\/]{5,})/iu',
            '/(?:договор(?:а)?|договора\s+потребительского\s+займа|договора\s+займа|индивидуальные\s+условия|номер\s+договора)[^.\n]{0,180}?(?:№|#|N)\s*([A-ZА-Я0-9\-\/]{5,})/iu',
            '/№\s*([A-ZА-Я0-9]+(?:-[A-ZА-Я0-9]+){1,4})/u',
        ];

        foreach ($patterns as $pattern) {
            if (preg_match_all($pattern, $text, $matches, PREG_SET_ORDER | PREG_OFFSET_CAPTURE) < 1) {
                continue;
            }

            foreach ($matches as $match) {
                $raw = (string) (($match[1][0] ?? '') ?: '');
                $offset = (int) (($match[0][1] ?? 0));
                $candidate = $this->sanitizeContractNumber($raw);
                if ($candidate === null) {
                    continue;
                }

                if (preg_match('/^(\d{6,})-\d{1,2}$/', $candidate, $numberMatch) === 1) {
                    $familyBase = (string) ($numberMatch[1] ?? '');
                    $familyCounts[$familyBase] = ($familyCounts[$familyBase] ?? 0) + 1;
                }

                $context = mb_strtolower((string) mb_strcut($text, max(0, $offset - 120), 260, 'UTF-8'), 'UTF-8');
                $score = 0;
                if (preg_match('/индивидуальн|договор|займа|кредита/u', $context) === 1) {
                    $score += 8;
                }
                if (preg_match('/лимитом\s+кредитования|потребительского\s+микрозайма/u', $context) === 1) {
                    $score += 8;
                }
                if (preg_match('/генеральн(?:ому|ого)?\s+договор(?:у|а)?\s+страхования|договор(?:у|а)?\s+страхования|полис|сертификат|код\s+активации/u', $context) === 1
                    && preg_match('/займа|кредита|индивидуальн|транша/u', $context) !== 1) {
                    $score -= 12;
                }
                if (preg_match('/№|номер/u', $context) === 1) {
                    $score += 3;
                }
                if (preg_match('/кл-/iu', $candidate) === 1) {
                    $score += 4;
                }
                if (preg_match('/заявлени[ея]\s+о\s+предоставлении\s+дополнительных\s+услуг/u', $context) === 1) {
                    $score += 1;
                }

                if ($score <= 0) {
                    continue;
                }

                $candidates[] = [
                    'value' => $candidate,
                    'score' => $score,
                    'offset' => $offset,
                ];
            }
        }

        if ($candidates === []) {
            return null;
        }

        foreach ($candidates as &$candidate) {
            $value = (string) ($candidate['value'] ?? '');
            if (preg_match('/^(\d{6,})-\d{1,2}$/', $value, $numberMatch) === 1) {
                $familyBase = (string) ($numberMatch[1] ?? '');
                if (($familyCounts[$familyBase] ?? 0) >= 1) {
                    $candidate['value'] = $familyBase;
                    $candidate['score'] = (int) ($candidate['score'] ?? 0) + 4;
                }
            }
        }
        unset($candidate);

        usort($candidates, static function (array $left, array $right): int {
            return [$right['score'] ?? 0, strlen((string) ($right['value'] ?? '')), $left['offset'] ?? PHP_INT_MAX]
                <=> [$left['score'] ?? 0, strlen((string) ($left['value'] ?? '')), $right['offset'] ?? PHP_INT_MAX];
        });

        return (string) ($candidates[0]['value'] ?? '');
    }

    private function extractContractDate(string $text): ?string
    {
        $candidates = [];

        $russianPatterns = [
            [
                'pattern' => '/индивидуальные\s+условия[\s\S]{0,240}?(?:№|#|N)\s*[A-ZА-Я0-9\-\/]{5,}[\s\S]{0,120}?[гg]\.\s*[A-ZА-Яа-яЁё\-\s]{2,40}\s+[«"]?(\d{1,2})[»"]?[-\s]+([а-яё.]+)[-\s]+(\d{4})\s*г?\.?/iu',
                'score' => 28,
            ],
            [
                'pattern' => '/(?:индивидуальные\s+условия|договор(?:а)?(?:\s+потребительского\s+займа)?)\s*[^\n]{0,200}\n\s*[гg]\.\s*[A-ZА-Яа-яЁё\-\s]{2,40}\s+[«"]?(\d{1,2})[»"]?[-\s]+([а-яё.]+)[-\s]+(\d{4})\s*г?\.?/iu',
                'score' => 20,
            ],
            [
                'pattern' => '/(?:индивидуальные\s+условия|договор(?:а)?(?:\s+потребительского\s+займа)?)[^.\n]{0,160}?от\s+[«"]?(\d{1,2})[»"]?[-\s]+([а-яё.]+)[-\s]+(\d{4})/iu',
                'score' => 15,
            ],
            [
                'pattern' => '/(?:договор(?:а)?|индивидуальные\s+условия)[^.\n]{0,160}?(?:№|#|N)\s*[A-ZА-Я0-9\-\/]{5,}[^.\n]{0,80}?от\s*(\d{2})[.\-\/](\d{2})[.\-\/](\d{4})/iu',
                'score' => 16,
            ],
            [
                'pattern' => '/[гg]\.\s*[A-ZА-Яа-яЁё\-\s]{2,40}\s+[«"]?(\d{1,2})[»"]?[-\s]+([а-яё.]+)[-\s]+(\d{4})\s*г?\.?/iu',
                'score' => 14,
            ],
            [
                'pattern' => '/[гg]\.\s*[A-ZА-Яа-яЁё\-\s]{2,40}\s+(\d{2})[.\-\/](\d{2})[.\-\/](\d{4})/iu',
                'score' => 13,
            ],
            [
                'pattern' => '/дата\s+принятия\s+заявления\s+к\s+рассмотрению\s*:\s*[«"]?(\d{1,2})[»"]?[-\s]+([а-яё.]+)[-\s]+(\d{4})/iu',
                'score' => 11,
            ],
        ];

        foreach ($russianPatterns as $item) {
            if (preg_match_all($item['pattern'], $text, $matches, PREG_SET_ORDER) < 1) {
                continue;
            }

            foreach ($matches as $match) {
                $normalized = preg_match('/^\d{2}$/', (string) ($match[2] ?? '')) === 1
                    ? $this->normalizeNumericDate(
                        sprintf('%s.%s.%s', (string) ($match[1] ?? ''), (string) ($match[2] ?? ''), (string) ($match[3] ?? ''))
                    )
                    : $this->normalizeRussianDate(
                        (string) ($match[1] ?? ''),
                        (string) ($match[2] ?? ''),
                        (string) ($match[3] ?? '')
                    );

                if ($normalized !== null) {
                    $candidates[] = [
                        'date' => $normalized,
                        'score' => (int) $item['score'],
                    ];
                }
            }
        }

        if (preg_match_all('/\b(\d{2}[.\-\/]\d{2}[.\-\/]\d{4})\b/u', $text, $matches, PREG_OFFSET_CAPTURE) >= 1) {
            foreach ($matches[1] ?? [] as $match) {
                $rawDate = is_array($match) ? (string) ($match[0] ?? '') : (string) $match;
                $offset = is_array($match) ? (int) ($match[1] ?? 0) : 0;
                $normalized = $this->normalizeNumericDate($rawDate);

                if ($normalized === null) {
                    continue;
                }

                $context = mb_strtolower((string) mb_strcut($text, max(0, $offset - 120), 260, 'UTF-8'), 'UTF-8');
                $score = 0;
                if (preg_match('/индивидуальн|договор|займа|кредита/u', $context) === 1) {
                    $score += 8;
                }
                if (preg_match('/потребительского\s+микрозайма|лимитом\s+кредитования|полная\s+стоимость/u', $context) === 1) {
                    $score += 8;
                }
                if (preg_match('/дата\s+принятия\s+заявления/u', $context) === 1) {
                    $score += 6;
                }
                if (preg_match('/\bдата\s*:/u', $context) === 1) {
                    $score += 4;
                }
                if (preg_match('/г\.\s*[а-яё\-\s]{2,40}/u', $context) === 1) {
                    $score += 3;
                }
                if (preg_match('/паспорт|дата\s+выдачи|срок\s+действия|крайн(?:яя|ий)\s+дата|отказа/u', $context) === 1) {
                    $score -= 8;
                }
                if (preg_match('/федеральн(?:ого|ый)?\s+закона?|верховн(?:ого|ый)\s+суда|пленума|353-фз|2300-1/u', $context) === 1) {
                    $score -= 12;
                }
                if (preg_match('/генеральн(?:ому|ого)?\s+договор(?:у|а)?\s+страхования|договор(?:у|а)?\s+страхования|полис|страховщик/u', $context) === 1
                    && preg_match('/индивидуальн|договор(?:а)?\s+потребительского\s+займа|договор(?:а)?\s+займа|кредита/u', $context) !== 1) {
                    $score -= 12;
                }
                if (preg_match('/государственн(?:ый|ого)\s+реестр|реестров(?:ая|ой)\s+запис|регистрационн(?:ым|ого)\s+номер|включен[ао]?\s+в\s+государственн(?:ый|ого)\s+реестр/u', $context) === 1) {
                    $score -= 14;
                }

                if ($score <= 0) {
                    continue;
                }

                $candidates[] = [
                    'date' => $normalized,
                    'score' => $score,
                    'offset' => $offset,
                ];
            }
        }

        if ($candidates === []) {
            return null;
        }

        usort($candidates, static function (array $left, array $right): int {
            return [$right['score'] ?? 0, $left['offset'] ?? PHP_INT_MAX]
                <=> [$left['score'] ?? 0, $right['offset'] ?? PHP_INT_MAX];
        });

        return (string) ($candidates[0]['date'] ?? null);
    }

    private function extractRefundableAmount(string $text): ?string
    {
        $candidates = [];
        $patterns = [
            [
                'pattern' => '/Стоимость\s+страхования\s+составляет\s*([\d\s]+(?:[.,]\d{1,2})?)\s*(?:руб(?:лей|ля)?|₽)/iu',
                'score' => 26,
            ],
            [
                'pattern' => '/Стоимость\s+лицензионного\s+ключа\s*:\s*([\d\s]+(?:[.,]\d{1,2})?)\s*(?:руб(?:лей|ля)?|₽)/iu',
                'score' => 24,
            ],
            [
                'pattern' => '/Стоимость\s+предоставления\s+права\s+использования[\s\S]{0,220}?(\d[\d\s]*(?:[.,]\d{1,2})?)\s*(?:руб(?:лей|ля)?|₽)?/iu',
                'score' => 23,
            ],
            [
                'pattern' => '/Стоимость\s+страховой\s+услуги\s*:\s*([\d\s]+(?:[.,]\d{1,2})?)\s*(?:руб(?:лей|ля)?|₽)/iu',
                'score' => 22,
            ],
            [
                'pattern' => '/Стоимость\s+услуги\s*:\s*([\d\s]+(?:[.,]\d{1,2})?)\s*(?:руб(?:лей|ля)?|₽|рублей\s+\d+\s+копеек)/iu',
                'score' => 18,
            ],
            [
                'pattern' => '/Сумма\s+платы[^.]{0,220}?составлял[аи]?\s*([\d\s]+(?:[.,]\d{1,2})?)\s*(?:руб(?:лей|ля)?|₽)/iu',
                'score' => 21,
            ],
            [
                'pattern' => '/Вознаграждени[ея]\s+Лицензиата[^.\n]{0,160}?(\d[\d\s]*(?:[.,]\d{1,2})?)\s*(?:руб(?:лей|ля)?|₽)?/iu',
                'score' => 20,
            ],
            [
                'pattern' => '/(?:стоимость(?:ю)?(?:\s+страховой|\s+услуги)?(?:\s+составляет)?|в размере|стоимость)\s*[:\-—]?\s*([\d\s]+(?:[.,]\d{1,2})?)\s*(?:руб(?:лей|ля)?|₽)/iu',
                'score' => 12,
            ],
        ];

        foreach ($patterns as $item) {
            if (preg_match_all($item['pattern'], $text, $matches, PREG_SET_ORDER | PREG_OFFSET_CAPTURE) < 1) {
                continue;
            }

            foreach ($matches as $match) {
                $rawAmount = (string) (($match[1][0] ?? '') ?: '');
                $offset = (int) (($match[0][1] ?? 0));
                $amountOffset = (int) (($match[1][1] ?? $offset));
                $lineContext = $this->extractAmountLineContext($text, $amountOffset);
                $segment = $this->hasStructuredRefundablePriceSignal($lineContext)
                    ? $lineContext
                    : (string) mb_strcut($text, max(0, $offset - 220), 520, 'UTF-8');
                if (! $this->looksLikeServiceAmountContext($segment)) {
                    continue;
                }

                $value = $this->normalizeAmountToInt($rawAmount);
                if ($value <= 0) {
                    continue;
                }

                $score = (int) $item['score'];
                if (preg_match('/стоимость\s+страхования|стоимость\s+лицензионного\s+ключа|сумма\s+платы/u', $segment) === 1) {
                    $score += 4;
                }

                $contextWindow = (string) mb_strcut($text, max(0, $offset - 120), 240, 'UTF-8');
                $signature = $this->buildRefundableAmountSignature($contextWindow, $value);

                $candidates[] = [
                    'value' => $value,
                    'score' => $score,
                    'signature' => $signature,
                ];
            }
        }

        if ($candidates === []) {
            return null;
        }

        usort($candidates, static fn (array $left, array $right): int => ($right['score'] <=> $left['score']));

        $distinctServiceCandidates = [];
        foreach ($candidates as $candidate) {
            $score = (int) ($candidate['score'] ?? 0);
            $value = (int) ($candidate['value'] ?? 0);
            $signature = (string) ($candidate['signature'] ?? '');

            if ($score < 12 || $value <= 0 || $signature === '') {
                continue;
            }

            $distinctServiceCandidates[$signature] = $value;
        }

        if ($distinctServiceCandidates !== []) {
            $values = array_values($distinctServiceCandidates);
            $uniqueValues = array_values(array_unique($values));

            if (
                count($values) > 1
                && count($uniqueValues) === 1
                && preg_match('/powered\s+by\s+tcpdf|лицензионного\s+ключа|сертификат/u', mb_strtolower($text, 'UTF-8')) === 1
            ) {
                return $this->formatMoney($uniqueValues[0]);
            }

            if (count($values) > 1) {
                return $this->formatMoney(array_sum($values));
            }

            return $this->formatMoney($values[0]);
        }

        $topScore = (int) ($candidates[0]['score'] ?? 0);
        $topValue = null;

        foreach ($candidates as $candidate) {
            if (((int) ($candidate['score'] ?? 0)) < ($topScore - 1)) {
                continue;
            }

            $value = (int) ($candidate['value'] ?? 0);
            if ($value > 0) {
                $topValue = $value;
                break;
            }
        }

        if ($topValue === null) {
            return null;
        }

        return $this->formatMoney($topValue);
    }

    private function looksLikeServiceAmountContext(string $segment): bool
    {
        $normalized = mb_strtolower(preg_replace('/\s+/u', ' ', $segment) ?? $segment, 'UTF-8');
        $hasExplicitServicePriceMarker = $this->hasStructuredRefundablePriceSignal($normalized)
            || preg_match('/в\s+размере/u', $normalized) === 1;

        if (
            $hasExplicitServicePriceMarker
            && preg_match('/стоимость\s+одной\s+единицы\s+лекарства|не\s+подлежит\s+возмещению|компенсац(?:ии|ия)\s+стоимости/u', $normalized) !== 1
        ) {
            return true;
        }

        if (! $hasExplicitServicePriceMarker && preg_match('/количество\s+токенов|токен(?:ы|ов)|реестров(?:ая|ой)\s+запис|свидетельств|интеллектуальной\s+собственности|стоимость\s+одной\s+единицы\s+лекарства|не\s+подлежит\s+возмещению|компенсац(?:ии|ия)\s+стоимости|powered\s+by\s+tcpdf|ред\.\s*\d+/u', $normalized) === 1) {
            return false;
        }

        if (preg_match('/сумма\s+займа|сумма\s+кредита|размер\s+займа|кредитн(?:ый|ого)\s+лимит|лимит\s+кредитования|полная\s+стоимость(?:\s+потребительского)?\s+(?:займа|кредита)|размер\s+полной\s+стоимости\s+кредита|общая\s+сумма\s+платежей\s+заемщика|график\s+платежей|сумма\s+платежа|размер\s+платежа|ежемесячн(?:ый|ого)\s+платеж|основной\s+долг|задолженност|процентн(?:ая|ой)\s+ставк|процент|проценты|годовых|страховая\s+сумма|страхов(?:ой|ая)\s+выплат|размер\s+страховых\s+выплат|лимит|транш|единовременн(?:ый|ого)\s+платеж|срок\s+страхования|срок\s+действия\s+лицензии|территория\s+действия|количество\s+токенов/u', $normalized) === 1) {
            return false;
        }

        return preg_match('/дополнительн|услуг|программ|психолог|доктор|онлайн-доктор|электронный\s+доктор|юнитим|экодиджитал|лицензионн|ключ|витамед|cashmed|call4life|страх|полис|сертификат|добровольное\s+оформление|буд[ь ]+в\s+курсе|velstar|клик\s*it|clickservice|виртуальн(?:ая|ой)\s+клиник|amulex|забота\s+от\s+соседа|национальн(?:ая|ой)\s+юридическ/u', $normalized) === 1;
    }

    private function hasStructuredRefundablePriceSignal(string $segment): bool
    {
        return preg_match(
            '/стоим(?:ость|остью|ости)(?:\s+(?:лицензионного\s+ключа|страхования|страховой\s+услуги|услуги|лицензии|программы))?(?:\s+составляет|:)?|стоимость\s+предоставления\s+права(?:\s+на\s+использование)?|сумма\s+платы|вознаграждени[ея]\s+лицензиата/u',
            $segment
        ) === 1;
    }

    private function extractAmountLineContext(string $text, int $offset): string
    {
        $safeOffset = max(0, min(strlen($text), $offset));
        $prefix = substr($text, 0, $safeOffset);
        $lineStart = strrpos($prefix, "\n");
        $lineStart = $lineStart === false ? 0 : $lineStart + 1;
        $lineEnd = strpos($text, "\n", $safeOffset);
        $lineEnd = $lineEnd === false ? strlen($text) : $lineEnd;
        $line = substr($text, $lineStart, max(0, $lineEnd - $lineStart)) ?: '';

        if ($lineStart <= 0) {
            return trim($line);
        }

        $previousPrefix = substr($text, 0, max(0, $lineStart - 1));
        $previousLineStart = strrpos($previousPrefix, "\n");
        $previousLineStart = $previousLineStart === false ? 0 : $previousLineStart + 1;
        $previousLine = substr($text, $previousLineStart, max(0, $lineStart - 1 - $previousLineStart)) ?: '';

        return trim($previousLine.' '.$line);
    }

    private function normalizeCompanyName(mixed $value): ?string
    {
        if (! is_string($value)) {
            return null;
        }

        $candidate = trim(preg_replace('/\s+/u', ' ', $value) ?? $value);
        if ($candidate === '') {
            return null;
        }

        $candidate = preg_replace(
            '/^Обществ(?:о|ом)\s+с\s+ограниченной\s+ответственностью\s+Микрокредитная\s+компания\s+/iu',
            'ООО МКК ',
            $candidate
        ) ?? $candidate;
        $candidate = preg_replace(
            '/^Обществ(?:о|ом)\s+с\s+ограниченной\s+ответственностью\s+Микрофинансовая\s+компания\s+/iu',
            'ООО МФК ',
            $candidate
        ) ?? $candidate;
        $candidate = preg_replace('/^Акционерное\s+общество\s+/iu', 'АО ', $candidate) ?? $candidate;
        $candidate = preg_replace('/\s*\((?:сокращенн(?:ое|ого)\s+наименование|зарегистрировано).*$/iu', '', $candidate) ?? $candidate;
        $candidate = preg_replace('/\s+При\s+перечислении\s+транша.*$/iu', '', $candidate) ?? $candidate;
        $candidate = trim($candidate, " \t\n\r\0\x0B,.;:-");

        return $candidate !== '' ? $candidate : null;
    }

    private function sanitizeContractNumber(mixed $value): ?string
    {
        if (! is_string($value)) {
            return null;
        }

        $candidate = preg_replace('/\s+/u', '', trim($value)) ?? trim($value);
        $candidate = trim($candidate, " \t\n\r\0\x0B№#:");
        if ($candidate === '' || preg_match('/\d/u', $candidate) !== 1) {
            return null;
        }

        if (preg_match('/(?:^|[-\/])\d{0,3}фз$/iu', $candidate) === 1 || str_contains(mb_strtolower($candidate, 'UTF-8'), 'фз')) {
            return null;
        }

        $lower = mb_strtolower($candidate, 'UTF-8');
        if (in_array($lower, ['условие', 'договор', 'займа', 'кредита', 'заявление'], true)) {
            return null;
        }

        if (
            str_contains($lower, 'contract-part')
            || str_contains($lower, 'dogovor-part')
            || str_contains($lower, 'tract-part')
            || preg_match('/(?:^|[-_\/])(part|page|лист|страниц[аы]?)\d*$/iu', $candidate) === 1
        ) {
            return null;
        }

        if (preg_match('/[A-ZА-Я]/iu', $candidate) === 1 && preg_match_all('/\d/u', $candidate) < 4) {
            return null;
        }

        if (preg_match('/^(\d{6,})-\d{1,2}$/', $candidate, $matches) === 1) {
            return (string) ($matches[1] ?? $candidate);
        }

        return preg_match('/^[A-ZА-Я0-9\-\/]{5,}$/iu', $candidate) === 1 ? $candidate : null;
    }

    private function normalizeNumericDate(string $value): ?string
    {
        $normalized = str_replace(['/', '-'], '.', trim($value));
        if (preg_match('/^\d{2}\.\d{2}\.\d{4}$/', $normalized) !== 1) {
            return null;
        }

        [$day, $month, $year] = explode('.', $normalized);
        $formatted = sprintf('%04d-%02d-%02d', (int) $year, (int) $month, (int) $day);

        return $this->looksReasonableDate($formatted) ? $formatted : null;
    }

    private function normalizeRussianDate(string $day, string $monthName, string $year): ?string
    {
        $months = [
            'января' => 1,
            'янв' => 1,
            'янв.' => 1,
            'февраля' => 2,
            'фев' => 2,
            'фев.' => 2,
            'марта' => 3,
            'мар' => 3,
            'мар.' => 3,
            'апреля' => 4,
            'апр' => 4,
            'апр.' => 4,
            'мая' => 5,
            'май' => 5,
            'июня' => 6,
            'июн' => 6,
            'июн.' => 6,
            'июля' => 7,
            'июл' => 7,
            'июл.' => 7,
            'августа' => 8,
            'авг' => 8,
            'авг.' => 8,
            'сентября' => 9,
            'сен' => 9,
            'сен.' => 9,
            'октября' => 10,
            'окт' => 10,
            'окт.' => 10,
            'ноября' => 11,
            'ноя' => 11,
            'ноя.' => 11,
            'декабря' => 12,
            'дек' => 12,
            'дек.' => 12,
        ];

        $monthKey = mb_strtolower(trim($monthName), 'UTF-8');
        $monthKey = rtrim($monthKey, '.').(str_ends_with($monthKey, '.') ? '.' : '');
        $month = $months[$monthKey] ?? $months[rtrim($monthKey, '.')] ?? null;
        if ($month === null) {
            return null;
        }

        $formatted = sprintf('%04d-%02d-%02d', (int) $year, $month, (int) $day);

        return $this->looksReasonableDate($formatted) ? $formatted : null;
    }

    private function looksReasonableDate(string $value): bool
    {
        if (preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $value, $matches) !== 1) {
            return false;
        }

        $year = (int) ($matches[1] ?? 0);
        $month = (int) ($matches[2] ?? 0);
        $day = (int) ($matches[3] ?? 0);
        if (! checkdate($month, $day, $year)) {
            return false;
        }

        $currentYear = (int) date('Y');

        return $year >= 2010 && $year <= ($currentYear + 1);
    }

    private function normalizeAmountToInt(mixed $rawAmount): int
    {
        if (! is_string($rawAmount) || trim($rawAmount) === '') {
            return 0;
        }

        $normalized = preg_replace('/[^\d,.]/u', '', $rawAmount) ?? '';
        $normalized = str_replace(',', '.', $normalized);
        if ($normalized === '') {
            return 0;
        }

        if (! is_numeric($normalized)) {
            return 0;
        }

        return (int) round((float) $normalized);
    }

    private function formatMoney(int $value): string
    {
        return number_format($value, 0, ',', ' ').' ₽';
    }

    private function buildRefundableAmountSignature(string $segment, int $value): string
    {
        $normalized = mb_strtolower(preg_replace('/\s+/u', ' ', $segment) ?? $segment, 'UTF-8');
        $normalized = preg_replace('/https?:\/\/\S+/u', '', $normalized) ?? $normalized;
        $normalized = preg_replace('/\d+/u', '#', $normalized) ?? $normalized;

        return sha1($value.'|'.$normalized);
    }
}
