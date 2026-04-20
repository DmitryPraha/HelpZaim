<?php

namespace App\Services;

use App\Models\Upload;
use App\Services\StatementTemplates\GenericRefundTemplate;
use App\Services\StatementTemplates\InsuranceOrMfoRefundTemplate;
use App\Services\StatementTemplates\InsuranceRefundTemplate;
use App\Services\StatementTemplates\MfoServiceRefundTemplate;
use App\Services\StatementTemplates\PartnerServiceRefundTemplate;
use App\Services\StatementTemplates\StatementTemplateInterface;

class StatementDraftService
{
    public const VERSION = '2026.03.02-draft-v3';

    /**
     * @param  array{
     *     summary?:?string,
     *     contract_number?:?string,
     *     matched_brands?:list<array{key:string,label:string,default_template_strategy:?string,default_recipient_type:string,default_recipient_label:?string}>,
     *     known_services?:list<array{key:string,label:string,category:string,template_strategy:?string,excerpt:string,legal_basis:list<string>,demands?:list<string>,attachments?:list<string>,recipient_type?:?string,recipient_label?:?string,recipient_directory_key?:?string,recipient_contact_points?:list<string>,recipient_legal_address?:?string,recipient_requisites?:?string,brand_key?:string,brand_label?:string,observed_amounts?:list<string>}>,
     *     template_strategy?:array{key:string,label:string,source:string},
     *     services?:list<array{type:string,label:string,excerpt:string}>,
     *     domain?:array{
     *         recipient_type?:?string,
     *         recipient_entity?:?string,
     *         recipient_label?:?string,
     *         mfo?:?string,
     *         insurer?:?string,
     *         partner_service?:?string,
     *         recipient_source?:string,
     *         recipient_contact_points?:list<string>,
     *         refundable_amount?:?string,
     *         recommended_channel?:string,
     *         legal_basis?:list<string>
     *     }
     * }  $analysisPayload
     */
    public function buildPayload(Upload $upload, array $analysisPayload): array
    {
        $domain = $analysisPayload['domain'] ?? [];
        $borrower = is_array($analysisPayload['borrower'] ?? null) ? $analysisPayload['borrower'] : [];
        $company = is_array($analysisPayload['company'] ?? null) ? $analysisPayload['company'] : [];
        $companyName = $analysisPayload['company_name'] ?? ($company['name'] ?? null);
        $companyShortName = $analysisPayload['company_short_name'] ?? ($company['short_name'] ?? null);
        $recipient = $this->resolveRecipientLabel($domain, $companyName);
        $recipientType = $domain['recipient_type'] ?? 'unknown';
        $contractNumber = $analysisPayload['contract_number'] ?? '[номер договора]';
        $refundableAmount = $domain['refundable_amount'] ?? '[сумма к возврату]';
        $knownServices = $analysisPayload['known_services'] ?? [];
        $services = array_column($analysisPayload['services'] ?? [], 'label');
        $serviceList = array_column($knownServices, 'label');
        $serviceList = $serviceList !== []
            ? array_values(array_unique($serviceList))
            : ($services !== [] ? array_values(array_unique($services)) : ['дополнительные платные услуги']);
        $legalBasis = $domain['legal_basis'] ?? ['Отказ от навязанной дополнительной услуги и требование возврата денежных средств'];
        $summary = $analysisPayload['summary'] ?? 'По результатам автоматического анализа договора выявлены признаки навязанных услуг.';
        $template = $this->resolveTemplate($recipientType);
        $templateStrategy = $analysisPayload['template_strategy'] ?? [
            'key' => 'default',
            'label' => 'Базовый возврат',
            'source' => 'default',
        ];
        $patternProfile = $this->resolvePatternProfile(
            $knownServices,
            $analysisPayload['matched_brands'] ?? [],
            $domain,
            $templateStrategy
        );

        $payload = [
            'version' => self::VERSION,
            'contract_date' => $analysisPayload['contract_date'] ?? null,
            'cooling_period_days_left' => $analysisPayload['cooling_period_days_left'] ?? null,
            'cooling_period_valid' => (bool) ($analysisPayload['cooling_period_valid'] ?? false),
            ...$template->build($upload->uuid, [
                'recipient' => $recipient,
                'contract_number' => $contractNumber,
                'refundable_amount' => $refundableAmount,
                'services' => $serviceList,
                'legal_basis' => $legalBasis,
                'summary' => $summary,
                'delivery_channel' => $domain['recommended_channel'] ?? 'Через официальный канал для обращений адресата',
            ]),
        ];

        $payload['recipient_meta'] = [
            'source' => $domain['recipient_source'] ?? 'default',
            'recipient_email' => $domain['recipient_email'] ?? null,
            'legal_address' => $domain['recipient_legal_address'] ?? ($analysisPayload['company_address'] ?? ($company['address'] ?? null)),
            'requisites' => $domain['recipient_requisites'] ?? $this->buildCompanyRequisites(
                $analysisPayload['company_inn'] ?? ($company['inn'] ?? null),
                $analysisPayload['company_ogrn'] ?? ($company['ogrn'] ?? null),
            ),
            'contact_points' => array_values(array_filter($domain['recipient_contact_points'] ?? [], static fn ($item): bool => is_string($item) && trim($item) !== '')),
            'company_name' => $companyName,
            'company_short_name' => $companyShortName,
            'company_inn' => $analysisPayload['company_inn'] ?? ($company['inn'] ?? null),
            'company_ogrn' => $analysisPayload['company_ogrn'] ?? ($company['ogrn'] ?? null),
        ];
        $payload['borrower'] = $borrower;
        $payload['company'] = [
            'name' => $companyName,
            'short_name' => $companyShortName,
            'inn' => $analysisPayload['company_inn'] ?? ($company['inn'] ?? null),
            'ogrn' => $analysisPayload['company_ogrn'] ?? ($company['ogrn'] ?? null),
            'address' => $analysisPayload['company_address'] ?? ($company['address'] ?? null),
            'domain' => $analysisPayload['company_domain'] ?? ($company['domain'] ?? null),
            'email' => $domain['recipient_email'] ?? ($company['email'] ?? null),
        ];

        $payload = $this->applyTemplateStrategy(
            $payload,
            $templateStrategy,
            $knownServices
        );

        $phraseLibrary = new LegalPhraseLibraryService();
        $payload['pattern_profile'] = $patternProfile;
        $payload['legal_phrases'] = $phraseLibrary->resolve([
            'strategy' => $payload['strategy'] ?? $templateStrategy,
            'recipient_type' => $recipientType,
            'known_services' => $knownServices,
            'pattern_profile' => $patternProfile,
        ]);
        $payload['delivery_actions'] = $this->buildDeliveryActions($payload, $analysisPayload);

        return $payload;
    }

    private function resolveRecipientLabel(array $domain, mixed $companyName): string
    {
        $companyLabel = is_string($companyName) && trim($companyName) !== '' ? trim($companyName) : null;
        $recipientType = is_string($domain['recipient_type'] ?? null) ? trim((string) $domain['recipient_type']) : null;

        if (in_array($recipientType, ['mfo', 'insurer_or_mfo', 'unknown', ''], true) && $companyLabel !== null) {
            return $companyLabel;
        }

        return $domain['recipient_label']
            ?? $domain['mfo']
            ?? $domain['insurer']
            ?? $domain['partner_service']
            ?? $companyLabel
            ?? '[Наименование адресата]';
    }

    private function buildCompanyRequisites(mixed $inn, mixed $ogrn): ?string
    {
        $parts = [];

        if (is_string($inn) && trim($inn) !== '') {
            $parts[] = 'ИНН '.trim($inn);
        }

        if (is_string($ogrn) && trim($ogrn) !== '') {
            $parts[] = 'ОГРН '.trim($ogrn);
        }

        return $parts !== [] ? implode(', ', $parts) : null;
    }

    /**
     * @param  array{
     *     version:string,
     *     template:string,
     *     recipient_type:string,
     *     recipient_label:string,
     *     delivery_channel:string,
     *     sections:array{
     *         header:array{recipient:string,recipient_type_label:string,sender:string,sender_contacts:string},
     *         title:string,
     *         summary:string,
     *         facts:array{contract_number:string,services:list<string>,refundable_amount:string},
     *         demands:list<string>,
     *         legal_basis:list<string>,
     *         attachments:list<string>,
     *         footer:array{date_placeholder:string,signature_placeholder:string,technical_reference:string}
     *     }
     * }  $draftPayload
     */
    public function render(array $draftPayload): string
    {
        $sections = $draftPayload['sections'];

        return trim(implode("\n\n", [
            'Кому: '.$sections['header']['recipient'],
            'Тип адресата: '.$sections['header']['recipient_type_label'],
            'От: '.$sections['header']['sender']."\n".'Контакты: '.$sections['header']['sender_contacts'],
            'ЗАЯВЛЕНИЕ'."\n".$sections['title'],
            'Прошу рассмотреть настоящее заявление по договору № '.$sections['facts']['contract_number'].'. '.$sections['summary'],
            'Выявленные услуги: '.implode(', ', $sections['facts']['services']).'.',
            'Требования:'."\n".'- '.implode("\n- ", $sections['demands']),
            'Основания:'."\n".'- '.implode("\n- ", $sections['legal_basis']),
            'Приложения:'."\n".'- '.implode("\n- ", $sections['attachments']),
            'Рекомендуемый канал отправки: '.$draftPayload['delivery_channel'],
            'Дата: '.$sections['footer']['date_placeholder']."\n".'Подпись: '.$sections['footer']['signature_placeholder'],
            'Технический идентификатор анализа: '.$sections['footer']['technical_reference'],
        ]));
    }

    private function resolveTemplate(string $recipientType): StatementTemplateInterface
    {
        return match ($recipientType) {
            'insurer' => new InsuranceRefundTemplate(),
            'insurer_or_mfo' => new InsuranceOrMfoRefundTemplate(),
            'mfo' => new MfoServiceRefundTemplate(),
            'partner_service' => new PartnerServiceRefundTemplate(),
            default => new GenericRefundTemplate(),
        };
    }

    /**
     * @param  array{
     *     version:string,
     *     template:string,
     *     recipient_type:string,
     *     recipient_label:string,
     *     delivery_channel:string,
     *     sections:array{
     *         header:array{recipient:string,recipient_type_label:string,sender:string,sender_contacts:string},
     *         title:string,
     *         summary:string,
     *         facts:array{contract_number:string,services:list<string>,refundable_amount:string},
     *         demands:list<string>,
     *         legal_basis:list<string>,
     *         attachments:list<string>,
     *         footer:array{date_placeholder:string,signature_placeholder:string,technical_reference:string}
     *     }
     * }  $payload
     * @param  array{key:string,label:string,source:string}  $templateStrategy
     * @param  list<array{key:string,label:string,category:string,template_strategy:?string,excerpt:string,legal_basis:list<string>,demands?:list<string>,attachments?:list<string>,recipient_type?:?string,recipient_label?:?string,recipient_directory_key?:?string,recipient_contact_points?:list<string>,recipient_legal_address?:?string,recipient_requisites?:?string,brand_key?:string,brand_label?:string,observed_amounts?:list<string>}>  $knownServices
     * @return array<string, mixed>
     */
    private function applyTemplateStrategy(array $payload, array $templateStrategy, array $knownServices): array
    {
        $strategyKey = $templateStrategy['key'] ?? 'default';
        $strategyConfig = config('template_strategies.'.$strategyKey, config('template_strategies.default'));

        $payload['strategy'] = [
            'key' => $strategyKey,
            'label' => $templateStrategy['label'] ?? ($strategyConfig['label'] ?? $strategyKey),
            'source' => $templateStrategy['source'] ?? 'default',
        ];

        if (is_string($strategyConfig['title_override'] ?? null) && $strategyConfig['title_override'] !== '') {
            $payload['sections']['title'] = $strategyConfig['title_override'];
        }

        if (is_string($strategyConfig['intro_suffix'] ?? null) && $strategyConfig['intro_suffix'] !== '') {
            $payload['sections']['summary'] = rtrim($payload['sections']['summary'], '.').' '.$strategyConfig['intro_suffix'];
        }

        $prependDemands = array_values(array_filter($strategyConfig['demands_prepend'] ?? [], static fn ($item): bool => is_string($item) && $item !== ''));
        if ($prependDemands !== []) {
            $payload['sections']['demands'] = array_values(array_unique(array_merge($prependDemands, $payload['sections']['demands'])));
        }

        $extraLegalBasis = array_values(array_filter($strategyConfig['legal_basis_append'] ?? [], static fn ($item): bool => is_string($item) && $item !== ''));
        $serviceDemands = [];
        $serviceAttachments = [];
        foreach ($knownServices as $service) {
            if (! empty($service['legal_basis'])) {
                $extraLegalBasis = array_merge($extraLegalBasis, $service['legal_basis']);
            }
            if (! empty($service['demands'])) {
                $serviceDemands = array_merge($serviceDemands, array_values(array_filter($service['demands'], static fn ($item): bool => is_string($item) && $item !== '')));
            }
            if (! empty($service['attachments'])) {
                $serviceAttachments = array_merge($serviceAttachments, array_values(array_filter($service['attachments'], static fn ($item): bool => is_string($item) && $item !== '')));
            }
        }
        if ($extraLegalBasis !== []) {
            $payload['sections']['legal_basis'] = array_values(array_unique(array_merge($payload['sections']['legal_basis'], $extraLegalBasis)));
        }

        if ($serviceDemands !== []) {
            $payload['sections']['demands'] = array_values(array_unique(array_merge($serviceDemands, $payload['sections']['demands'])));
        }

        if ($serviceAttachments !== []) {
            $payload['sections']['attachments'] = array_values(array_unique(array_merge($payload['sections']['attachments'], $serviceAttachments)));
        }

        return $payload;
    }

    /**
     * @param  list<array{key:string,label:string,category:string,template_strategy:?string,excerpt:string,legal_basis:list<string>,demands?:list<string>,attachments?:list<string>,recipient_type?:?string,recipient_label?:?string,recipient_directory_key?:?string,recipient_contact_points?:list<string>,recipient_legal_address?:?string,recipient_requisites?:?string,brand_key?:string,brand_label?:string,observed_amounts?:list<string>}>  $knownServices
     * @param  list<array{key:string,label:string,default_template_strategy:?string,default_recipient_type:string,default_recipient_label:?string}>  $matchedBrands
     * @param  array{recipient_type?:?string,recipient_label?:?string}  $domain
     * @param  array{key:string,label:string,source:string}  $templateStrategy
     * @return array{
     *     brand_key:?string,
     *     brand_label:?string,
     *     service_key:?string,
     *     service_label:?string,
     *     recipient_type:?string,
     *     recipient_label:?string,
     *     strategy_key:string
     * }
     */
    private function resolvePatternProfile(array $knownServices, array $matchedBrands, array $domain, array $templateStrategy): array
    {
        $service = $knownServices[0] ?? null;
        $brand = $matchedBrands[0] ?? null;

        return [
            'brand_key' => is_array($service) && isset($service['brand_key']) ? (string) $service['brand_key'] : (is_array($brand) && isset($brand['key']) ? (string) $brand['key'] : null),
            'brand_label' => is_array($service) && isset($service['brand_label']) ? (string) $service['brand_label'] : (is_array($brand) && isset($brand['label']) ? (string) $brand['label'] : null),
            'service_key' => is_array($service) && isset($service['key']) ? (string) $service['key'] : null,
            'service_label' => is_array($service) && isset($service['label']) ? (string) $service['label'] : null,
            'recipient_type' => isset($domain['recipient_type']) && is_string($domain['recipient_type']) ? $domain['recipient_type'] : null,
            'recipient_label' => isset($domain['recipient_label']) && is_string($domain['recipient_label']) ? $domain['recipient_label'] : null,
            'strategy_key' => (string) ($templateStrategy['key'] ?? 'default'),
        ];
    }

    /**
     * @param  array<string, mixed>  $payload
     * @param  array<string, mixed>  $analysisPayload
     * @return array{
     *     channel_summary:string,
     *     where_to_send:list<string>,
     *     what_to_attach:list<string>,
     *     what_to_duplicate:list<string>
     * }
     */
    private function buildDeliveryActions(array $payload, array $analysisPayload): array
    {
        $sections = is_array($payload['sections'] ?? null) ? $payload['sections'] : [];
        $domain = is_array($analysisPayload['domain'] ?? null) ? $analysisPayload['domain'] : [];
        $recipientMeta = is_array($payload['recipient_meta'] ?? null) ? $payload['recipient_meta'] : [];
        $recipientType = is_string($payload['recipient_type'] ?? null) ? $payload['recipient_type'] : null;
        $recipientLabel = is_string($payload['recipient_label'] ?? null) ? $payload['recipient_label'] : null;
        $mfo = is_string($domain['mfo'] ?? null) ? $domain['mfo'] : null;
        $contactPoints = array_values(array_filter($recipientMeta['contact_points'] ?? [], static fn ($item): bool => is_string($item) && trim($item) !== ''));
        $attachments = array_values(array_unique(array_values(array_filter($sections['attachments'] ?? [], static fn ($item): bool => is_string($item) && trim($item) !== ''))));
        $duplicates = [];

        if ($recipientType === 'partner_service') {
            if (is_string($mfo) && $mfo !== '' && $mfo !== $recipientLabel) {
                $duplicates[] = 'Продублировать уведомление в '.$mfo;
            } else {
                $duplicates[] = 'Продублировать уведомление кредитору по договору займа';
            }
        }

        if ($recipientType === 'insurer' && is_string($mfo) && $mfo !== '') {
            $duplicates[] = 'При необходимости уведомить '.$mfo.' о направлении отказа страховщику';
        }

        if ($contactPoints === []) {
            $contactPoints[] = (string) ($payload['delivery_channel'] ?? 'Через официальный канал адресата');
        }

        return [
            'channel_summary' => (string) ($payload['delivery_channel'] ?? 'Через официальный канал адресата'),
            'where_to_send' => $contactPoints,
            'what_to_attach' => $attachments,
            'what_to_duplicate' => $duplicates,
        ];
    }
}
