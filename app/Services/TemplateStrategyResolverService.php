<?php

namespace App\Services;

class TemplateStrategyResolverService
{
    /**
     * @param  list<string>  $knownSites
     * @param  list<string>  $knownSiteKeys
     * @param  list<array{key:string,label:string,category:string,template_strategy:?string,excerpt:string,legal_basis:list<string>}>  $knownServices
     * @param  list<array{key:string,label:string,default_template_strategy:?string,default_recipient_type:string,default_recipient_label:?string}>  $matchedBrands
     * @param  array<string, bool>  $signals
     * @return array{key:string,label:string,source:string}
     */
    public function resolve(array $knownSites, array $knownSiteKeys, array $knownServices, array $matchedBrands, array $signals): array
    {
        $knownLenders = config('known_lenders.catalog', []);

        foreach ($knownServices as $service) {
            $strategy = $service['template_strategy'] ?? null;

            if (is_string($strategy) && $strategy !== '') {
                return [
                    'key' => $strategy,
                    'label' => $this->strategyLabel($strategy),
                    'source' => 'known_service',
                ];
            }
        }

        foreach ($matchedBrands as $brand) {
            $strategy = $brand['default_template_strategy'] ?? null;

            if (is_string($strategy) && $strategy !== '') {
                return [
                    'key' => $strategy,
                    'label' => $this->strategyLabel($strategy),
                    'source' => 'brand_profile',
                ];
            }
        }

        foreach ($knownSiteKeys as $siteKey) {
            foreach ($knownLenders as $entry) {
                if (($entry['key'] ?? null) !== $siteKey) {
                    continue;
                }

                $strategy = $entry['template_strategy'] ?? null;

                if (is_string($strategy) && $strategy !== '') {
                    return [
                        'key' => $strategy,
                        'label' => $this->strategyLabel($strategy),
                        'source' => 'known_site',
                    ];
                }
            }
        }

        if (($signals['has_software_access'] ?? false) === true) {
            return [
                'key' => 'software_access_refund',
                'label' => $this->strategyLabel('software_access_refund'),
                'source' => 'signal',
            ];
        }

        if (($signals['has_legal_consultation'] ?? false) === true) {
            return [
                'key' => 'legal_consultation_refund',
                'label' => $this->strategyLabel('legal_consultation_refund'),
                'source' => 'signal',
            ];
        }

        if (($signals['has_mixed_bundle'] ?? false) === true) {
            return [
                'key' => 'mixed_bundle_refund',
                'label' => $this->strategyLabel('mixed_bundle_refund'),
                'source' => 'signal',
            ];
        }

        if (($signals['has_insurance'] ?? false) === true) {
            return [
                'key' => 'insurance_refund_30_days',
                'label' => $this->strategyLabel('insurance_refund_30_days'),
                'source' => 'signal',
            ];
        }

        if (($signals['has_partner_service'] ?? false) === true || ($signals['has_services'] ?? false) === true) {
            return [
                'key' => 'ancillary_bundle_refund',
                'label' => $this->strategyLabel('ancillary_bundle_refund'),
                'source' => 'signal',
            ];
        }

        return [
            'key' => 'default',
            'label' => $this->strategyLabel('default'),
            'source' => 'default',
        ];
    }

    private function strategyLabel(string $key): string
    {
        return (string) (config('template_strategies.'.$key.'.label') ?? $key);
    }
}
