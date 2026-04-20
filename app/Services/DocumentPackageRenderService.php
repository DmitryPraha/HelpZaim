<?php

namespace App\Services;

use App\Models\DocumentPackage;
use App\Models\Upload;
use App\Services\DocumentTemplates\AncillaryBundleDocumentTemplate;
use App\Services\DocumentTemplates\DefaultDocumentTemplate;
use App\Services\DocumentTemplates\DocumentTemplateInterface;
use App\Services\DocumentTemplates\JobLossBundleDocumentTemplate;
use App\Services\DocumentTemplates\LegalConsultationDocumentTemplate;
use App\Services\DocumentTemplates\MixedBundleDocumentTemplate;
use App\Services\DocumentTemplates\MoneymanHealthBundleDocumentTemplate;
use App\Services\DocumentTemplates\PsychServiceRefundDocumentTemplate;
use App\Services\DocumentTemplates\ScoreServiceRefundDocumentTemplate;
use App\Services\DocumentTemplates\SoftwareAccessDocumentTemplate;

class DocumentPackageRenderService
{
    public const TEMPLATE_VERSION = 'legal-rf-2026.03-v5';

    /**
     * @return array{
     *     template_key:string,
     *     template_version:string,
     *     technical_reference:string,
     *     recipient_type:string,
     *     delivery_channel:string,
     *     sender_profile:array{
     *         name:string,
     *         contacts:string,
     *         address:?string,
     *         postal_code:?string,
     *         identity_label:?string,
     *         document_series:?string,
     *         document_number:?string,
     *         document_issued_at:?string,
     *         document_issued_by:?string,
     *         signature_block:list<string>
     *     },
     *     delivery_guide:array{
     *         title:string,
     *         intro:string,
     *         channel_summary:string,
     *         where_to_send:list<string>,
     *         what_to_attach:list<string>,
     *         what_to_duplicate:list<string>
     *     },
     *     parties:array{
     *         recipient:string,
     *         recipient_role:string,
     *         sender_name:string,
     *         sender_contacts:string,
     *         sender_address:?string,
     *         sender_identity:?string,
     *         sender_postal_code:?string,
     *         sender_document_series:?string,
     *         sender_document_number:?string,
     *         sender_document_issued_at:?string,
     *         sender_document_issued_by:?string
     *     },
     *     sections:array{
     *         subject:string,
     *         title:string,
     *         intro:string,
     *         circumstances:list<string>,
     *         legal_basis:list<string>,
     *         demands:list<string>,
     *         attachments:list<string>,
     *         signing:array{date_placeholder:string,signature_placeholder:string,signature_block:list<string>}
     *     }
     * }
     */
    public function build(Upload $upload, DocumentPackage $package): array
    {
        $draft = $this->applyReviewOverrides($upload->draft_payload ?? [], $package);
        $strategyKey = (string) ($draft['strategy']['key'] ?? 'default');
        $brandKey = is_array($draft['pattern_profile'] ?? null) && isset($draft['pattern_profile']['brand_key']) && is_string($draft['pattern_profile']['brand_key'])
            ? $draft['pattern_profile']['brand_key']
            : $this->inferBrandKey($upload, $draft);
        $template = $this->resolveBrandTemplate($brandKey) ?? $this->resolveTemplate($strategyKey);

        return $template->build(
            self::TEMPLATE_VERSION,
            $upload,
            $package,
            $draft
        );
    }

    private function resolveBrandTemplate(?string $brandKey): ?DocumentTemplateInterface
    {
        return (new BrandDocumentTemplateResolverService())->resolve($brandKey);
    }

    private function resolveTemplate(string $strategyKey): DocumentTemplateInterface
    {
        return match ($strategyKey) {
            'moneyman_health_bundle' => new MoneymanHealthBundleDocumentTemplate(),
            'score_service_refund' => new ScoreServiceRefundDocumentTemplate(),
            'psych_service_refund' => new PsychServiceRefundDocumentTemplate(),
            'job_loss_bundle_refund' => new JobLossBundleDocumentTemplate(),
            'ancillary_bundle_refund' => new AncillaryBundleDocumentTemplate(),
            'software_access_refund' => new SoftwareAccessDocumentTemplate(),
            'legal_consultation_refund' => new LegalConsultationDocumentTemplate(),
            'mixed_bundle_refund' => new MixedBundleDocumentTemplate(),
            default => new DefaultDocumentTemplate(),
        };
    }

    /**
     * @param  array<string, mixed>  $draft
     * @return array<string, mixed>
     */
    private function applyReviewOverrides(array $draft, DocumentPackage $package): array
    {
        $overrideDirectoryKey = is_string($package->recipient_override_directory_key) && trim($package->recipient_override_directory_key) !== ''
            ? trim($package->recipient_override_directory_key)
            : null;
        $overrideType = is_string($package->recipient_override_type) && $package->recipient_override_type !== ''
            ? $package->recipient_override_type
            : null;
        $overrideLabel = is_string($package->recipient_override_label) && trim($package->recipient_override_label) !== ''
            ? trim($package->recipient_override_label)
            : null;
        $overrideChannel = is_string($package->recipient_override_channel) && trim($package->recipient_override_channel) !== ''
            ? trim($package->recipient_override_channel)
            : null;

        if ($overrideDirectoryKey === null && $overrideType === null && $overrideLabel === null && $overrideChannel === null) {
            return $draft;
        }

        if ($overrideDirectoryKey !== null) {
            $draft = $this->applyDirectoryPreset($draft, $overrideDirectoryKey);
        }

        if ($overrideType !== null) {
            $draft['recipient_type'] = $overrideType;
        }

        if ($overrideLabel !== null) {
            $draft['recipient_label'] = $overrideLabel;
            if (is_array($draft['sections']['header'] ?? null)) {
                $draft['sections']['header']['recipient'] = $overrideLabel;
            }
        }

        if ($overrideChannel !== null) {
            $draft['delivery_channel'] = $overrideChannel;
        }

        if (is_array($draft['recipient_meta'] ?? null)) {
            $draft['recipient_meta']['source'] = $overrideDirectoryKey !== null ? 'review_directory_override' : 'review_override';

            if ($overrideChannel !== null) {
                $draft['recipient_meta']['contact_points'] = [$overrideChannel];
            }
        }

        if (is_array($draft['delivery_actions'] ?? null)) {
            if ($overrideChannel !== null) {
                $draft['delivery_actions']['channel_summary'] = $overrideChannel;
                $draft['delivery_actions']['where_to_send'] = [$overrideChannel];
            }

            if ($overrideType === 'partner_service' && empty($draft['delivery_actions']['what_to_duplicate'])) {
                $draft['delivery_actions']['what_to_duplicate'] = ['Продублировать уведомление кредитору по договору займа'];
            }
        }

        if (is_array($draft['sections']['header'] ?? null) && $overrideType !== null) {
            $draft['sections']['header']['recipient_type_label'] = $this->recipientRoleLabel($overrideType);
        }

        return $draft;
    }

    /**
     * @param  array<string, mixed>  $draft
     * @return array<string, mixed>
     */
    private function applyDirectoryPreset(array $draft, string $overrideDirectoryKey): array
    {
        if ($overrideDirectoryKey === 'mfo:current') {
            $draft['recipient_type'] = 'mfo';

            if (is_array($draft['recipient_meta'] ?? null)) {
                $draft['recipient_meta']['source'] = 'review_current_mfo';
            }

            if (is_array($draft['sections']['header'] ?? null)) {
                $draft['sections']['header']['recipient_type_label'] = $this->recipientRoleLabel('mfo');
            }

            return $draft;
        }

        $resolved = (new RecipientDirectoryService())->resolve($overrideDirectoryKey);
        $resolvedType = $this->recipientTypeFromDirectoryKey($overrideDirectoryKey);

        $draft['recipient_type'] = $resolvedType;

        if ($resolved['label'] !== null) {
            $draft['recipient_label'] = $resolved['label'];

            if (is_array($draft['sections']['header'] ?? null)) {
                $draft['sections']['header']['recipient'] = $resolved['label'];
            }
        }

        if ($resolved['channel'] !== null) {
            $draft['delivery_channel'] = $resolved['channel'];
        }

        if (is_array($draft['sections']['header'] ?? null)) {
            $draft['sections']['header']['recipient_type_label'] = $this->recipientRoleLabel($resolvedType);
        }

        $draft['recipient_meta'] = [
            'source' => 'review_directory_override',
            'contact_points' => $resolved['contact_points'],
            'legal_address' => $resolved['legal_address'],
            'requisites' => $resolved['requisites'],
        ];

        $deliveryActions = is_array($draft['delivery_actions'] ?? null) ? $draft['delivery_actions'] : [];
        $deliveryActions['channel_summary'] = $resolved['channel'] ?? ($draft['delivery_channel'] ?? 'Через официальный канал адресата');
        $deliveryActions['where_to_send'] = $resolved['contact_points'] !== [] ? $resolved['contact_points'] : [$deliveryActions['channel_summary']];

        if ($resolvedType === 'partner_service' && empty($deliveryActions['what_to_duplicate'])) {
            $deliveryActions['what_to_duplicate'] = ['Продублировать уведомление кредитору по договору займа'];
        }

        if ($resolvedType === 'insurer' && empty($deliveryActions['what_to_duplicate'])) {
            $deliveryActions['what_to_duplicate'] = ['Продублировать обращение кредитору, через которого оформлялась услуга'];
        }

        $draft['delivery_actions'] = $deliveryActions;

        return $draft;
    }

    private function recipientTypeFromDirectoryKey(string $directoryKey): string
    {
        if (str_starts_with($directoryKey, 'partner.')) {
            return 'partner_service';
        }

        if (str_starts_with($directoryKey, 'insurer.')) {
            return 'insurer';
        }

        if (str_starts_with($directoryKey, 'mfo.')) {
            return 'mfo';
        }

        return 'mfo';
    }

    private function recipientRoleLabel(string $recipientType): string
    {
        return match ($recipientType) {
            'mfo' => 'МФО',
            'insurer' => 'Страховая компания',
            'partner_service' => 'Партнёрский сервис',
            'insurer_or_mfo' => 'Страховая компания или МФО',
            default => 'Адресат',
        };
    }

    /**
     * @param  array<string, mixed>  $draft
     */
    private function inferBrandKey(Upload $upload, array $draft): ?string
    {
        $analysis = is_array($upload->analysis_payload ?? null) ? $upload->analysis_payload : [];
        $catalog = config('refund_pattern_matrix.catalog', []);
        if (! is_array($catalog)) {
            return null;
        }

        $needles = [];

        foreach (($analysis['matched_brands'] ?? []) as $brand) {
            if (is_string($brand) && trim($brand) !== '') {
                $needles[] = mb_strtolower(trim($brand));
                continue;
            }

            if (! is_array($brand)) {
                continue;
            }

            foreach (['key', 'label'] as $field) {
                if (is_string($brand[$field] ?? null) && trim((string) $brand[$field]) !== '') {
                    $needles[] = mb_strtolower(trim((string) $brand[$field]));
                }
            }
        }

        foreach ([
            $analysis['company_domain'] ?? null,
            $analysis['company_name'] ?? null,
            $draft['company']['domain'] ?? null,
            $draft['company']['name'] ?? null,
        ] as $candidate) {
            if (is_string($candidate) && trim($candidate) !== '') {
                $needles[] = mb_strtolower(trim($candidate));
            }
        }

        $needles = array_values(array_unique(array_filter($needles)));
        if ($needles === []) {
            return null;
        }

        foreach ($catalog as $brandKey => $profile) {
            if (! is_string($brandKey) || ! is_array($profile)) {
                continue;
            }

            $brandNeedles = [];

            if (is_string($profile['brand_label'] ?? null) && trim((string) $profile['brand_label']) !== '') {
                $brandNeedles[] = mb_strtolower(trim((string) $profile['brand_label']));
            }

            foreach (($profile['services'] ?? []) as $service) {
                if (! is_array($service)) {
                    continue;
                }

                foreach (($service['patterns'] ?? []) as $pattern) {
                    if (is_string($pattern) && trim($pattern) !== '') {
                        $brandNeedles[] = mb_strtolower(trim($pattern));
                    }
                }
            }

            $brandNeedles[] = mb_strtolower($brandKey);
            $brandNeedles = array_values(array_unique(array_filter($brandNeedles)));

            foreach ($needles as $needle) {
                foreach ($brandNeedles as $brandNeedle) {
                    if ($brandNeedle !== '' && (str_contains($needle, $brandNeedle) || str_contains($brandNeedle, $needle))) {
                        return $brandKey;
                    }
                }
            }
        }

        return null;
    }
}
