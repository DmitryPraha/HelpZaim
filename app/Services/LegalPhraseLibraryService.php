<?php

namespace App\Services;

class LegalPhraseLibraryService
{
    /**
     * @param  array{
     *     strategy?:array{key?:string,label?:string,source?:string},
     *     recipient_type?:?string,
     *     known_services?:list<array{key:string,label:string,category:string}>,
     *     pattern_profile?:array<string, mixed>
     * }  $context
     * @return array{keys:list<string>,blocks:list<array{key:string,text:string}>,closing_intro:?string}
     */
    public function resolve(array $context): array
    {
        $strategyKey = (string) ($context['strategy']['key'] ?? 'default');
        $keys = config('legal_phrase_library.strategy_sets.'.$strategyKey, config('legal_phrase_library.strategy_sets.default', []));
        $patternProfile = is_array($context['pattern_profile'] ?? null) ? $context['pattern_profile'] : [];
        $brandKey = isset($patternProfile['brand_key']) && is_string($patternProfile['brand_key']) ? $patternProfile['brand_key'] : null;
        $serviceKey = isset($patternProfile['service_key']) && is_string($patternProfile['service_key']) ? $patternProfile['service_key'] : null;

        if (is_string($brandKey) && $brandKey !== '') {
            $keys = array_merge(
                $keys,
                config('legal_phrase_library.brand_sets.'.$brandKey, [])
            );
        }

        if (is_string($brandKey) && $brandKey !== '' && is_string($serviceKey) && $serviceKey !== '') {
            $keys = array_merge(
                $keys,
                config('legal_phrase_library.brand_service_sets.'.$brandKey.':'.$serviceKey, [])
            );
        }

        $recipientType = $context['recipient_type'] ?? null;
        if ($recipientType === 'partner_service' && ! in_array('partner_service_notice', $keys, true)) {
            $keys[] = 'partner_service_notice';
        }

        $knownServices = $context['known_services'] ?? [];
        $categories = array_values(array_unique(array_filter(array_map(
            static fn (array $service): ?string => isset($service['category']) && is_string($service['category']) ? $service['category'] : null,
            $knownServices
        ))));

        if (in_array('software_access', $categories, true)) {
            $keys[] = 'software_access_optional';
            $keys[] = 'software_access_termination';
        }

        if (in_array('legal_service', $categories, true) || in_array('health_service', $categories, true)) {
            $keys[] = 'legal_service_optional';
        }

        $keys = array_values(array_unique(array_filter($keys, static fn ($item): bool => is_string($item) && $item !== 'closing_request_intro')));
        $blocks = [];

        foreach ($keys as $key) {
            $text = config('legal_phrase_library.blocks.'.$key);

            if (! is_string($text) || $text === '') {
                continue;
            }

            $blocks[] = [
                'key' => $key,
                'text' => $text,
            ];
        }

        $closingIntro = config('legal_phrase_library.blocks.closing_request_intro');

        return [
            'keys' => array_column($blocks, 'key'),
            'blocks' => $blocks,
            'closing_intro' => is_string($closingIntro) && $closingIntro !== '' ? $closingIntro : null,
        ];
    }
}
