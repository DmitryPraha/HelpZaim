<?php

namespace App\Services;

class BrandRefundProfileService
{
    /**
     * @param  list<string>  $knownSiteKeys
     * @return list<array{
     *     key:string,
     *     brand_label:string,
     *     default_template_strategy:?string,
     *     default_recipient:array{
     *         type:string,
     *         label:?string,
     *         channel:?string,
     *         contact_points:list<string>,
     *         legal_address:?string,
     *         requisites:?string,
     *         directory_key:?string
     *     },
     *     services:list<array<string, mixed>>
     * }>
     */
    public function match(array $knownSiteKeys): array
    {
        $catalog = config('refund_pattern_matrix.catalog', []);
        $matched = [];
        $recipientDirectory = new RecipientDirectoryService();

        foreach ($knownSiteKeys as $siteKey) {
            $profile = $catalog[$siteKey] ?? null;

            if (! is_array($profile)) {
                continue;
            }

            $resolvedRecipient = $recipientDirectory->resolve(
                isset($profile['default_recipient']['directory_key']) ? (string) $profile['default_recipient']['directory_key'] : null,
                is_array($profile['default_recipient'] ?? null) ? $profile['default_recipient'] : []
            );

            $matched[] = [
                'key' => $siteKey,
                'brand_label' => (string) ($profile['brand_label'] ?? $siteKey),
                'default_template_strategy' => isset($profile['default_template_strategy']) ? (string) $profile['default_template_strategy'] : null,
                'default_recipient' => [
                    'type' => (string) ($profile['default_recipient']['type'] ?? 'mfo'),
                    'label' => $resolvedRecipient['label'],
                    'channel' => $resolvedRecipient['channel'],
                    'contact_points' => $resolvedRecipient['contact_points'],
                    'legal_address' => $resolvedRecipient['legal_address'],
                    'requisites' => $resolvedRecipient['requisites'],
                    'directory_key' => isset($profile['default_recipient']['directory_key']) ? (string) $profile['default_recipient']['directory_key'] : null,
                ],
                'services' => array_values(array_filter($profile['services'] ?? [], static fn ($item): bool => is_array($item))),
            ];
        }

        return $matched;
    }

    /**
     * @param  list<array{
     *     key:string,
     *     brand_label:string,
     *     default_template_strategy:?string,
     *     default_recipient:array{type:string,label:?string,channel:?string,contact_points:list<string>,legal_address:?string,requisites:?string,directory_key:?string},
     *     services:list<array<string, mixed>>
     * }>  $profiles
     * @return list<array{
     *     key:string,
     *     label:string,
     *     category:string,
     *     brand_key:string,
     *     brand_label:string,
     *     template_strategy:?string,
     *     excerpt:string,
     *     legal_basis:list<string>,
     *     demands:list<string>,
     *     attachments:list<string>,
     *     recipient_type:?string,
     *     recipient_label:?string,
     *     recipient_directory_key:?string,
     *     recipient_contact_points:list<string>,
     *     recipient_legal_address:?string,
     *     recipient_requisites:?string,
     *     observed_amounts:list<string>,
     *     delivery_channel:?string
     * }>
     */
    public function detectServices(string $text, array $profiles): array
    {
        $textLower = mb_strtolower($text);
        $matched = [];
        $recipientDirectory = new RecipientDirectoryService();
        $serviceDirectory = new ServiceDirectoryService();

        foreach ($profiles as $profile) {
            foreach ($profile['services'] as $service) {
                $patterns = array_values(array_filter($service['patterns'] ?? [], static fn ($item): bool => is_string($item) && $item !== ''));

                foreach ($patterns as $pattern) {
                    $offset = mb_stripos($textLower, mb_strtolower($pattern));

                    if ($offset === false) {
                        continue;
                    }

                    $resolvedRecipient = $recipientDirectory->resolve(
                        isset($service['recipient_directory_key']) ? (string) $service['recipient_directory_key'] : null,
                        [
                            'label' => $service['recipient_label'] ?? null,
                            'channel' => $service['delivery_channel'] ?? null,
                        ]
                    );
                    $resolvedService = $serviceDirectory->resolve(
                        isset($service['service_directory_key']) ? (string) $service['service_directory_key'] : ((isset($service['key']) && is_string($service['key'])) ? $service['key'] : null),
                        $service
                    );

                    $matched[$service['key']] = [
                        'key' => (string) ($service['key'] ?? $pattern),
                        'label' => (string) ($resolvedService['label'] ?? $service['label'] ?? $pattern),
                        'category' => (string) ($resolvedService['category'] ?? $service['category'] ?? 'other'),
                        'service_directory_key' => isset($service['service_directory_key']) ? (string) $service['service_directory_key'] : null,
                        'brand_key' => $profile['key'],
                        'brand_label' => $profile['brand_label'],
                        'template_strategy' => isset($service['template_strategy']) ? (string) $service['template_strategy'] : null,
                        'excerpt' => $this->extractExcerpt($text, (int) $offset, 96),
                        'legal_basis' => $this->stringList($service['legal_basis'] ?? []),
                        'demands' => $this->stringList($service['demands'] ?? []),
                        'attachments' => $this->stringList($service['attachments'] ?? []),
                        'recipient_type' => isset($service['recipient_type']) ? (string) $service['recipient_type'] : null,
                        'recipient_label' => $resolvedRecipient['label'],
                        'recipient_directory_key' => isset($service['recipient_directory_key']) ? (string) $service['recipient_directory_key'] : null,
                        'recipient_contact_points' => $resolvedRecipient['contact_points'],
                        'recipient_legal_address' => $resolvedRecipient['legal_address'],
                        'recipient_requisites' => $resolvedRecipient['requisites'],
                        'observed_amounts' => $this->stringList($service['observed_amounts'] ?? []),
                        'delivery_channel' => $resolvedRecipient['channel']
                            ?? ($profile['default_recipient']['channel'] ?? null),
                    ];

                    break;
                }
            }
        }

        return array_values($matched);
    }

    /**
     * @param  list<array{
     *     key:string,
     *     brand_label:string,
     *     default_template_strategy:?string,
     *     default_recipient:array{type:string,label:?string,channel:?string,legal_address:?string,requisites:?string},
     *     services:list<array<string, mixed>>
     * }>  $profiles
     * @return list<array{
     *     key:string,
     *     label:string,
      *     default_template_strategy:?string,
      *     default_recipient_type:string,
     *     default_recipient_label:?string,
     *     default_channel:?string,
     *     contact_points:list<string>,
     *     legal_address:?string,
     *     requisites:?string,
     *     directory_key:?string
     * }>
     */
    public function summarize(array $profiles): array
    {
        return array_map(static function (array $profile): array {
            return [
                'key' => $profile['key'],
                'label' => $profile['brand_label'],
                'default_template_strategy' => $profile['default_template_strategy'],
                'default_recipient_type' => $profile['default_recipient']['type'] ?? 'mfo',
                'default_recipient_label' => $profile['default_recipient']['label'] ?? null,
                'default_channel' => $profile['default_recipient']['channel'] ?? null,
                'contact_points' => $profile['default_recipient']['contact_points'] ?? [],
                'legal_address' => $profile['default_recipient']['legal_address'] ?? null,
                'requisites' => $profile['default_recipient']['requisites'] ?? null,
                'directory_key' => $profile['default_recipient']['directory_key'] ?? null,
            ];
        }, $profiles);
    }

    /**
     * @param  array<int, mixed>  $items
     * @return list<string>
     */
    private function stringList(array $items): array
    {
        return array_values(array_filter($items, static fn ($item): bool => is_string($item) && $item !== ''));
    }

    private function extractExcerpt(string $text, int $offset, int $radius): string
    {
        $start = max(0, $offset - $radius);
        $length = ($radius * 2) + 32;
        $excerpt = mb_substr($text, $start, $length);
        $excerpt = trim(preg_replace('/\s+/u', ' ', $excerpt) ?? $excerpt);

        if ($start > 0) {
            $excerpt = '...'.$excerpt;
        }

        if (($start + $length) < mb_strlen($text)) {
            $excerpt .= '...';
        }

        return $excerpt;
    }
}
