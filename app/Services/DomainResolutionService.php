<?php

namespace App\Services;

class DomainResolutionService
{
    /**
     * @param  list<string>  $organizations
     * @param  list<string>  $amounts
     * @param  list<array{type:string,label:string,excerpt:string}>  $services
     * @param  list<array{key:string,label:string,category:string,template_strategy:?string,excerpt:string,legal_basis:list<string>,recipient_type?:?string,recipient_label?:?string,recipient_directory_key?:?string,recipient_contact_points?:list<string>,recipient_legal_address?:?string,recipient_requisites?:?string,brand_key?:string,brand_label?:string,delivery_channel?:?string}>  $knownServices
     * @param  list<array{key:string,label:string,default_template_strategy:?string,default_recipient_type:string,default_recipient_label:?string,default_channel?:?string,contact_points?:list<string>,legal_address?:?string,requisites?:?string,directory_key?:?string}>  $matchedBrands
     * @param  array<string, bool>  $signals
     * @param  list<string>  $serviceAmounts
     * @return array{
     *     recipient_type:?string,
     *     recipient_entity:?string,
     *     recipient_label:?string,
     *     mfo:?string,
     *     insurer:?string,
     *     partner_service:?string,
     *     recipient_source:string,
     *     recipient_legal_address:?string,
     *     recipient_requisites:?string,
     *     recipient_contact_points:list<string>,
     *     detected_emails:list<string>,
     *     detected_urls:list<string>,
     *     refundable_amount:?string,
     *     recommended_channel:string,
     *     legal_basis:list<string>
     * }
     */
    public function resolve(
        array $organizations,
        array $amounts,
        array $services,
        array $knownServices,
        array $matchedBrands,
        array $signals,
        array $documentEmails = [],
        array $documentUrls = [],
        array $roleEntities = [],
        array $serviceAmounts = [],
    ): array
    {
        $mfo = $this->firstRoleEntity($roleEntities, 'lender') ?? $this->findFirstByKeywords($organizations, ['мфо', 'мфк', 'мкк', 'микрофин', 'микрокредит']);
        $insurer = $this->firstRoleEntity($roleEntities, 'insurer') ?? $this->findFirstByKeywords($organizations, ['страх', 'insurance', 'иншур']);
        $partnerService = $this->findPartnerServiceTarget($knownServices);
        $recipient = $this->detectRecipient($mfo, $insurer, $partnerService, $knownServices, $matchedBrands, $signals, $documentEmails, $documentUrls, $roleEntities);
        $recipientType = $recipient['type'];
        $recipientLabel = $recipient['label'];

        return [
            'recipient_type' => $recipientType,
            'recipient_entity' => $recipientType,
            'recipient_label' => $recipientLabel,
            'mfo' => $mfo,
            'insurer' => $insurer,
            'partner_service' => $partnerService,
            'recipient_source' => $recipient['source'],
            'recipient_legal_address' => $recipient['legal_address'],
            'recipient_requisites' => $recipient['requisites'],
            'recipient_contact_points' => $recipient['contact_points'],
            'detected_emails' => $this->stringList($documentEmails),
            'detected_urls' => $this->stringList($documentUrls),
            'refundable_amount' => $this->detectRefundableAmount(
                $amounts,
                max(count($knownServices), count($services)),
                $serviceAmounts
            ),
            'recommended_channel' => $recipient['channel'],
            'legal_basis' => $this->detectLegalBasis($signals),
        ];
    }

    /**
     * @param  list<string>  $items
     * @param  list<string>  $keywords
     */
    private function findFirstByKeywords(array $items, array $keywords): ?string
    {
        foreach ($items as $item) {
            $haystack = mb_strtolower($item);

            foreach ($keywords as $keyword) {
                if (str_contains($haystack, $keyword)) {
                    return $item;
                }
            }
        }

        return null;
    }

    /**
     * @param  list<array{key:string,label:string,category:string,template_strategy:?string,excerpt:string,legal_basis:list<string>,recipient_type?:?string,recipient_label?:?string,recipient_directory_key?:?string,recipient_contact_points?:list<string>,recipient_legal_address?:?string,recipient_requisites?:?string,brand_key?:string,brand_label?:string,delivery_channel?:?string}>  $knownServices
     * @param  list<array{key:string,label:string,default_template_strategy:?string,default_recipient_type:string,default_recipient_label:?string,default_channel?:?string,contact_points?:list<string>,legal_address?:?string,requisites?:?string,directory_key?:?string}>  $matchedBrands
     * @param  array<string, bool>  $signals
     * @param  list<string>  $documentEmails
     * @param  list<string>  $documentUrls
     * @param  array{recipient?:list<string>,lender?:list<string>,partner?:list<string>,insurer?:list<string>,service_provider?:list<string>}  $roleEntities
     * @return array{type:?string,label:?string,source:string,channel:string,contact_points:list<string>,legal_address:?string,requisites:?string}
     */
    private function detectRecipient(
        ?string $mfo,
        ?string $insurer,
        ?string $partnerService,
        array $knownServices,
        array $matchedBrands,
        array $signals,
        array $documentEmails,
        array $documentUrls,
        array $roleEntities,
    ): array
    {
        $preferredPartnerRecipient = $this->resolveKnownServiceRecipient(
            $knownServices,
            $matchedBrands,
            $partnerService,
            $mfo,
            $insurer,
            $documentEmails,
            $documentUrls,
            static fn (array $service): bool => ($service['recipient_type'] ?? null) === 'partner_service'
        );

        if ($preferredPartnerRecipient !== null) {
            return $preferredPartnerRecipient;
        }

        if ($mfo !== null) {
            $brandMeta = $this->firstBrandMetaByRecipientType($matchedBrands, 'mfo', $mfo);
            $brandContactPoints = $this->stringList($brandMeta['contact_points'] ?? []);
            $brandChannel = is_string($brandMeta['default_channel'] ?? null) && trim((string) $brandMeta['default_channel']) !== ''
                ? trim((string) $brandMeta['default_channel'])
                : null;

            return [
                'type' => 'mfo',
                'label' => $mfo,
                'source' => $brandContactPoints !== [] ? 'brand_profile' : 'organization',
                'channel' => $brandChannel ?? $this->buildChannelFromContacts($documentEmails, $documentUrls) ?? $this->channelForRecipient('mfo'),
                'contact_points' => $this->buildContactPoints($brandContactPoints, $documentEmails, $documentUrls),
                'legal_address' => is_string($brandMeta['legal_address'] ?? null) ? $brandMeta['legal_address'] : null,
                'requisites' => is_string($brandMeta['requisites'] ?? null) ? $brandMeta['requisites'] : null,
            ];
        }

        $knownServiceRecipient = $this->resolveKnownServiceRecipient(
            $knownServices,
            $matchedBrands,
            $partnerService,
            $mfo,
            $insurer,
            $documentEmails,
            $documentUrls,
        );

        if ($knownServiceRecipient !== null) {
            return $knownServiceRecipient;
        }

        foreach ($matchedBrands as $brand) {
            $type = $brand['default_recipient_type'] ?? null;

            if (! is_string($type) || $type === '') {
                continue;
            }

            return [
                'type' => $type,
                'label' => $brand['default_recipient_label'] ?? $mfo ?? $insurer ?? $partnerService,
                'source' => 'brand_profile',
                'channel' => (is_string($brand['default_channel'] ?? null) && $brand['default_channel'] !== '')
                    ? $brand['default_channel']
                    : ($this->buildChannelFromContacts($documentEmails, $documentUrls) ?? $this->channelForRecipient($type)),
                'contact_points' => $this->buildContactPoints(
                    $this->stringList($brand['contact_points'] ?? []),
                    $documentEmails,
                    $documentUrls
                ),
                'legal_address' => isset($brand['legal_address']) && is_string($brand['legal_address']) ? $brand['legal_address'] : null,
                'requisites' => isset($brand['requisites']) && is_string($brand['requisites']) ? $brand['requisites'] : null,
            ];
        }

        if ($partnerService !== null) {
            return [
                'type' => 'partner_service',
                'label' => $partnerService ?? $this->firstRoleEntity($roleEntities, 'partner'),
                'source' => 'service_target',
                'channel' => $this->buildChannelFromContacts($documentEmails, $documentUrls) ?? $this->channelForRecipient('partner_service'),
                'contact_points' => $this->buildContactPoints([], $documentEmails, $documentUrls),
                'legal_address' => null,
                'requisites' => null,
            ];
        }

        if ($insurer !== null && ($signals['has_insurance'] ?? false)) {
            return [
                'type' => 'insurer',
                'label' => $insurer,
                'source' => 'organization',
                'channel' => $this->buildChannelFromContacts($documentEmails, $documentUrls) ?? $this->channelForRecipient('insurer'),
                'contact_points' => $this->buildContactPoints([], $documentEmails, $documentUrls),
                'legal_address' => null,
                'requisites' => null,
            ];
        }

        if ($mfo !== null || ($signals['has_services'] ?? false)) {
            $fallbackLabel = $mfo ?? $this->inferCounterpartyLabelFromContacts($documentEmails, $documentUrls);
            return [
                'type' => 'mfo',
                'label' => $fallbackLabel,
                'source' => $mfo !== null ? 'organization' : 'signal',
                'channel' => $this->buildChannelFromContacts($documentEmails, $documentUrls) ?? $this->channelForRecipient('mfo'),
                'contact_points' => $this->buildContactPoints([], $documentEmails, $documentUrls),
                'legal_address' => null,
                'requisites' => null,
            ];
        }

        $fallbackLabel = $mfo ?? $insurer ?? $partnerService ?? $this->inferCounterpartyLabelFromContacts($documentEmails, $documentUrls);

        return [
            'type' => null,
            'label' => $fallbackLabel,
            'source' => 'default',
            'channel' => $this->buildChannelFromContacts($documentEmails, $documentUrls) ?? 'Через официальный e-mail или личный кабинет адресата',
            'contact_points' => $this->buildContactPoints([], $documentEmails, $documentUrls),
            'legal_address' => null,
            'requisites' => null,
        ];
    }

    /**
     * @param  list<array{key:string,label:string,category:string,template_strategy:?string,excerpt:string,legal_basis:list<string>,recipient_type?:?string,recipient_label?:?string,recipient_directory_key?:?string,recipient_contact_points?:list<string>,recipient_legal_address?:?string,recipient_requisites?:?string,brand_key?:string,brand_label?:string,delivery_channel?:?string}>  $knownServices
     * @param  list<array{key:string,label:string,default_template_strategy:?string,default_recipient_type:string,default_recipient_label:?string,default_channel?:?string,contact_points?:list<string>,legal_address?:?string,requisites?:?string,directory_key?:?string}>  $matchedBrands
     * @return array{type:?string,label:?string,source:string,channel:string,contact_points:list<string>,legal_address:?string,requisites:?string}|null
     */
    private function resolveKnownServiceRecipient(
        array $knownServices,
        array $matchedBrands,
        ?string $partnerService,
        ?string $mfo,
        ?string $insurer,
        array $documentEmails,
        array $documentUrls,
        ?callable $filter = null,
    ): ?array {
        foreach ($knownServices as $service) {
            if ($filter !== null && ! $filter($service)) {
                continue;
            }

            $type = $service['recipient_type'] ?? null;
            $label = $service['recipient_label'] ?? null;

            if (! is_string($type) || $type === '') {
                continue;
            }

            $brandMeta = $this->findBrandMeta(
                $matchedBrands,
                isset($service['brand_key']) && is_string($service['brand_key']) ? $service['brand_key'] : null
            );

            return [
                'type' => $type,
                'label' => is_string($label) && $label !== '' ? $label : $partnerService ?? $mfo ?? $insurer,
                'source' => 'known_service',
                'channel' => (is_string($service['delivery_channel'] ?? null) && $service['delivery_channel'] !== '')
                    ? $service['delivery_channel']
                    : ($this->buildChannelFromContacts($documentEmails, $documentUrls) ?? $this->channelForRecipient($type)),
                'contact_points' => $this->buildContactPoints(
                    $this->stringList($service['recipient_contact_points'] ?? []) !== []
                        ? $this->stringList($service['recipient_contact_points'] ?? [])
                        : $brandMeta['contact_points'],
                    $documentEmails,
                    $documentUrls
                ),
                'legal_address' => isset($service['recipient_legal_address']) && is_string($service['recipient_legal_address']) && trim($service['recipient_legal_address']) !== ''
                    ? $service['recipient_legal_address']
                    : $brandMeta['legal_address'],
                'requisites' => isset($service['recipient_requisites']) && is_string($service['recipient_requisites']) && trim($service['recipient_requisites']) !== ''
                    ? $service['recipient_requisites']
                    : $brandMeta['requisites'],
            ];
        }

        return null;
    }

    /**
     * @param  list<string>  $amounts
     * @param  list<string>  $serviceAmounts
     */
    private function detectRefundableAmount(array $amounts, int $servicesCount, array $serviceAmounts = []): ?string
    {
        if ($serviceAmounts !== []) {
            $serviceParsed = [];
            foreach ($serviceAmounts as $amount) {
                $parsedValue = $this->parseAmount($amount);
                if ($parsedValue >= 100 && $parsedValue <= 50000) {
                    $serviceParsed[] = $parsedValue;
                }
            }

            if ($serviceParsed !== []) {
                $sum = array_sum($serviceParsed);

                return $sum >= 100 ? $this->formatAmount($sum) : null;
            }
        }

        if ($servicesCount <= 0) {
            return null;
        }

        if ($amounts === []) {
            return null;
        }

        $parsed = [];

        foreach ($amounts as $amount) {
            $parsedValue = $this->parseAmount($amount);

            if ($parsedValue > 0 && $parsedValue <= 50000) {
                $parsed[] = $parsedValue;
            }
        }

        if ($parsed === []) {
            return null;
        }

        $sliceLength = $servicesCount > 0 ? min(count($parsed), $servicesCount) : 1;
        $sum = array_sum(array_slice($parsed, 0, $sliceLength));

        return $sum >= 100 ? $this->formatAmount($sum) : null;
    }

    /**
     * @param  array<string, bool>  $signals
     * @return list<string>
     */
    private function detectLegalBasis(array $signals): array
    {
        $basis = ['Отказ от навязанной дополнительной услуги и требование возврата уплаченных средств'];

        if ($signals['has_insurance'] ?? false) {
            $basis[] = 'Отказ от страхового продукта, подключённого вместе с займом';
        }

        if ($signals['has_partner_service'] ?? false) {
            $basis[] = 'Отказ от партнёрского сервиса, не являющегося обязательным для займа';
        }

        if ($signals['has_notifications'] ?? false) {
            $basis[] = 'Прекращение платного информирования и возврат платы за уведомления';
        }

        if ($signals['has_subscription'] ?? false) {
            $basis[] = 'Отказ от подписки и прекращение дальнейших списаний';
        }

        if ($signals['has_software_access'] ?? false) {
            $basis[] = 'Отказ от платного лицензионного или цифрового доступа, оформленного как дополнительная услуга';
        }

        if ($signals['has_legal_consultation'] ?? false) {
            $basis[] = 'Отказ от услуги правовой консультации, не являющейся обязательным условием займа';
        }

        return $basis;
    }

    /**
     * @param  list<array{key:string,label:string,category:string,template_strategy:?string,excerpt:string,legal_basis:list<string>,recipient_type?:?string,recipient_label?:?string,brand_key?:string,brand_label?:string}>  $knownServices
     */
    private function findPartnerServiceTarget(array $knownServices): ?string
    {
        foreach ($knownServices as $service) {
            if (($service['recipient_type'] ?? null) !== 'partner_service') {
                continue;
            }

            $label = $service['recipient_label'] ?? $service['label'] ?? null;

            if (is_string($label) && $label !== '') {
                return $label;
            }
        }

        return null;
    }

    private function channelForRecipient(?string $recipientType): string
    {
        return match ($recipientType) {
            'insurer' => 'Направьте заявление в страховую по e-mail или через форму обращения',
            'partner_service' => 'Направьте заявление исполнителю партнёрской услуги и продублируйте в МФО как уведомление',
            'mfo' => 'Направьте заявление в МФО через e-mail, личный кабинет или официальный адрес для обращений',
            default => 'Через официальный e-mail или личный кабинет адресата',
        };
    }

    /**
     * @param  list<array{key:string,label:string,default_template_strategy:?string,default_recipient_type:string,default_recipient_label:?string,default_channel?:?string,contact_points?:list<string>,legal_address?:?string,requisites?:?string}>  $matchedBrands
     * @return array{contact_points:list<string>,legal_address:?string,requisites:?string}
     */
    private function findBrandMeta(array $matchedBrands, ?string $brandKey): array
    {
        if (! is_string($brandKey) || $brandKey === '') {
            return [
                'contact_points' => [],
                'legal_address' => null,
                'requisites' => null,
            ];
        }

        foreach ($matchedBrands as $brand) {
            if (($brand['key'] ?? null) !== $brandKey) {
                continue;
            }

            return [
                'contact_points' => $this->stringList($brand['contact_points'] ?? []),
                'legal_address' => isset($brand['legal_address']) && is_string($brand['legal_address']) ? $brand['legal_address'] : null,
                'requisites' => isset($brand['requisites']) && is_string($brand['requisites']) ? $brand['requisites'] : null,
            ];
        }

        return [
            'contact_points' => [],
            'legal_address' => null,
            'requisites' => null,
        ];
    }

    /**
     * @param  array<int, mixed>  $items
     * @return list<string>
     */
    private function stringList(array $items): array
    {
        return array_values(array_filter($items, static fn ($item): bool => is_string($item) && trim($item) !== ''));
    }

    /**
     * @param  array{recipient?:list<string>,lender?:list<string>,partner?:list<string>,insurer?:list<string>,service_provider?:list<string>}  $roleEntities
     */
    private function firstRoleEntity(array $roleEntities, string $role): ?string
    {
        $items = $this->stringList($roleEntities[$role] ?? []);

        return $items[0] ?? null;
    }

    /**
     * @param  list<string>  $base
     * @param  list<string>  $emails
     * @param  list<string>  $urls
     * @return list<string>
     */
    private function buildContactPoints(array $base, array $emails, array $urls): array
    {
        $points = $base;

        // If trusted contact points already resolved from brand/directory, do not
        // dilute them with every e-mail/URL detected in the document body.
        if ($points !== []) {
            $unique = [];

            foreach ($points as $point) {
                if ($point === '' || isset($unique[$point])) {
                    continue;
                }

                $unique[$point] = $point;
            }

            return array_values($unique);
        }

        foreach ($this->stringList($emails) as $email) {
            $points[] = 'E-mail: '.$email;
        }

        foreach ($this->stringList($urls) as $url) {
            $points[] = 'Сайт/личный кабинет: '.$url;
        }

        $unique = [];

        foreach ($points as $point) {
            if ($point === '' || isset($unique[$point])) {
                continue;
            }

            $unique[$point] = $point;
        }

        return array_values($unique);
    }

    /**
     * @param  list<string>  $emails
     * @param  list<string>  $urls
     */
    private function buildChannelFromContacts(array $emails, array $urls): ?string
    {
        $parts = [];
        $emails = $this->stringList($emails);
        $urls = $this->stringList($urls);

        if ($emails !== []) {
            $parts[] = 'на e-mail '.implode(', ', $emails);
        }

        if ($urls !== []) {
            $parts[] = 'через сайт/личный кабинет '.implode(', ', $urls);
        }

        return $parts !== [] ? 'Направьте заявление '.implode(' и продублируйте ', $parts).'.' : null;
    }

    /**
     * @param  list<string>  $emails
     * @param  list<string>  $urls
     */
    private function inferCounterpartyLabelFromContacts(array $emails, array $urls): ?string
    {
        $emails = $this->stringList($emails);
        if ($emails !== []) {
            $first = $emails[0];
            $domain = mb_strtolower((string) preg_replace('/^.*@/u', '', $first));
            if ($domain !== '') {
                return $domain;
            }
        }

        foreach ($this->stringList($urls) as $url) {
            $host = parse_url($url, PHP_URL_HOST);
            if (! is_string($host) || trim($host) === '') {
                continue;
            }

            $host = mb_strtolower($host);
            $host = preg_replace('/^www\./', '', $host) ?? $host;

            return $host;
        }

        return null;
    }

    private function parseAmount(string $amount): float
    {
        $normalized = str_replace(['₽', 'руб', 'руб.', 'рублей', 'рубля', ' '], '', mb_strtolower($amount));
        $normalized = str_replace(',', '.', $normalized);

        return (float) $normalized;
    }

    private function formatAmount(float $amount): string
    {
        $formatted = number_format($amount, 0, '.', ' ');

        return $formatted.' ₽';
    }

    /**
     * @param  list<array{key:string,label:string,default_template_strategy:?string,default_recipient_type:string,default_recipient_label:?string,default_channel?:?string,contact_points?:list<string>,legal_address?:?string,requisites?:?string,directory_key?:?string}>  $matchedBrands
     * @return array<string, mixed>
     */
    private function firstBrandMetaByRecipientType(array $matchedBrands, string $recipientType, ?string $preferredLabel = null): array
    {
        $normalizedPreferredLabel = $this->normalizeRecipientLabel($preferredLabel);

        if ($normalizedPreferredLabel !== null) {
            foreach ($matchedBrands as $brand) {
                if (($brand['default_recipient_type'] ?? null) !== $recipientType) {
                    continue;
                }

                $brandLabel = $this->normalizeRecipientLabel(
                    is_string($brand['default_recipient_label'] ?? null) && trim((string) $brand['default_recipient_label']) !== ''
                        ? (string) $brand['default_recipient_label']
                        : (is_string($brand['label'] ?? null) ? (string) $brand['label'] : null)
                );

                if ($brandLabel === null) {
                    continue;
                }

                if ($brandLabel === $normalizedPreferredLabel || str_contains($brandLabel, $normalizedPreferredLabel) || str_contains($normalizedPreferredLabel, $brandLabel)) {
                    return [
                        'contact_points' => $this->stringList($brand['contact_points'] ?? []),
                        'legal_address' => isset($brand['legal_address']) && is_string($brand['legal_address']) ? $brand['legal_address'] : null,
                        'requisites' => isset($brand['requisites']) && is_string($brand['requisites']) ? $brand['requisites'] : null,
                    ];
                }
            }
        }

        foreach ($matchedBrands as $brand) {
            if (($brand['default_recipient_type'] ?? null) !== $recipientType) {
                continue;
            }

            return $brand;
        }

        return [];
    }

    private function normalizeRecipientLabel(?string $label): ?string
    {
        if (! is_string($label) || trim($label) === '') {
            return null;
        }

        $normalized = mb_strtolower(trim($label), 'UTF-8');
        $normalized = preg_replace('/[«»"“”„]/u', '', $normalized) ?? $normalized;
        $normalized = preg_replace('/\s+/u', ' ', $normalized) ?? $normalized;

        return trim($normalized);
    }
}
