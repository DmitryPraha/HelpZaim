<?php

namespace App\Data;

class AnalysisResult
{
    /**
     * @param  list<string>  $organizations
     * @param  list<string>  $amounts
     * @param  list<string>  $knownSites
     * @param  list<array{key:string,label:string,default_template_strategy:?string,default_recipient_type:string,default_recipient_label:?string,default_channel?:?string,contact_points?:list<string>,legal_address?:?string,requisites?:?string,directory_key?:?string}>  $matchedBrands
     * @param  list<array{key:string,label:string,category:string,template_strategy:?string,excerpt:string,legal_basis:list<string>,demands?:list<string>,attachments?:list<string>,recipient_type?:?string,recipient_label?:?string,recipient_directory_key?:?string,recipient_contact_points?:list<string>,recipient_legal_address?:?string,recipient_requisites?:?string,brand_key?:string,brand_label?:string,observed_amounts?:list<string>}>  $knownServices
     * @param  list<array{type:string,label:string,excerpt:string}>  $services
     * @param  array<string, bool>  $signals
     * @param  array{key:string,label:string,source:string}  $templateStrategy
     * @param  ?int  $coolingPeriodDaysLeft
     * @param  array{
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
     * }  $domain
     */
    public function __construct(
        public readonly string $version,
        public readonly float $confidence,
        public readonly ?string $summary,
        public readonly string $documentType,
        public readonly ?string $companyName,
        public readonly ?string $companyInn,
        public readonly ?string $companyOgrn,
        public readonly ?string $contractNumber,
        public readonly ?string $contractDate,
        public readonly ?int $coolingPeriodDaysLeft,
        public readonly bool $coolingPeriodValid,
        public readonly array $organizations,
        public readonly array $amounts,
        public readonly array $knownSites,
        public readonly array $matchedBrands,
        public readonly array $knownServices,
        public readonly array $services,
        public readonly array $signals,
        public readonly array $templateStrategy,
        public readonly array $domain,
    ) {
    }

    public static function empty(string $version): self
    {
        return new self(
            version: $version,
            confidence: 0.0,
            summary: null,
            documentType: 'Не определён',
            companyName: null,
            companyInn: null,
            companyOgrn: null,
            contractNumber: null,
            contractDate: null,
            coolingPeriodDaysLeft: null,
            coolingPeriodValid: false,
            organizations: [],
            amounts: [],
            knownSites: [],
            matchedBrands: [],
            knownServices: [],
            services: [],
            signals: [],
            templateStrategy: [
                'key' => 'default',
                'label' => 'Базовый возврат',
                'source' => 'default',
            ],
            domain: [
                'recipient_type' => null,
                'recipient_entity' => null,
                'recipient_label' => null,
                'mfo' => null,
                'insurer' => null,
                'partner_service' => null,
                'recipient_source' => 'default',
                'recipient_legal_address' => null,
                'recipient_requisites' => null,
                'recipient_contact_points' => [],
                'detected_emails' => [],
                'detected_urls' => [],
                'refundable_amount' => null,
                'recommended_channel' => 'Через официальный e-mail или личный кабинет адресата',
                'legal_basis' => [],
            ],
        );
    }

    public function hasFindings(): bool
    {
        return $this->contractNumber !== null
            || $this->organizations !== []
            || $this->amounts !== []
            || $this->services !== [];
    }

    /**
     * @return array{
     *     version:string,
     *     confidence:float,
     *     summary:?string,
     *     document_type:string,
     *     company_name:?string,
     *     company_inn:?string,
     *     company_ogrn:?string,
     *     contract_number:?string,
     *     contract_date:?string,
     *     cooling_period_days_left:?int,
     *     cooling_period_valid:bool,
     *     organizations:list<string>,
     *     amounts:list<string>,
     *     known_sites:list<string>,
     *     matched_brands:list<array{key:string,label:string,default_template_strategy:?string,default_recipient_type:string,default_recipient_label:?string,default_channel?:?string,contact_points?:list<string>,legal_address?:?string,requisites?:?string,directory_key?:?string}>,
     *     known_services:list<array{key:string,label:string,category:string,template_strategy:?string,excerpt:string,legal_basis:list<string>,demands?:list<string>,attachments?:list<string>,recipient_type?:?string,recipient_label?:?string,recipient_directory_key?:?string,recipient_contact_points?:list<string>,recipient_legal_address?:?string,recipient_requisites?:?string,brand_key?:string,brand_label?:string,observed_amounts?:list<string>}>,
     *     services:list<array{type:string,label:string,excerpt:string}>,
     *     signals:array<string, bool>,
     *     template_strategy:array{key:string,label:string,source:string},
     *     domain:array{
     *         recipient_type:?string,
     *         recipient_entity:?string,
     *         recipient_label:?string,
     *         mfo:?string,
     *         insurer:?string,
     *         partner_service:?string,
     *         recipient_source:string,
     *         recipient_legal_address:?string,
     *         recipient_requisites:?string,
     *         recipient_contact_points:list<string>,
     *         detected_emails:list<string>,
     *         detected_urls:list<string>,
     *         refundable_amount:?string,
     *         recommended_channel:string,
     *         legal_basis:list<string>
     *     }
     * }
     */
    public function toArray(): array
    {
        return [
            'version' => $this->version,
            'confidence' => $this->confidence,
            'summary' => $this->summary,
            'document_type' => $this->documentType,
            'company_name' => $this->companyName,
            'company_inn' => $this->companyInn,
            'company_ogrn' => $this->companyOgrn,
            'contract_number' => $this->contractNumber,
            'contract_date' => $this->contractDate,
            'cooling_period_days_left' => $this->coolingPeriodDaysLeft,
            'cooling_period_valid' => $this->coolingPeriodValid,
            'organizations' => array_values($this->organizations),
            'amounts' => array_values($this->amounts),
            'known_sites' => array_values($this->knownSites),
            'matched_brands' => array_values($this->matchedBrands),
            'known_services' => array_values($this->knownServices),
            'services' => array_values($this->services),
            'signals' => $this->signals,
            'template_strategy' => $this->templateStrategy,
            'domain' => $this->domain,
        ];
    }
}
