<?php

namespace App\Services\DocumentTemplates;

use App\Data\SenderProfile;
use App\Models\DocumentPackage;
use App\Models\Upload;

abstract class AbstractDocumentTemplate implements DocumentTemplateInterface
{
    public function build(string $templateVersion, Upload $upload, DocumentPackage $package, array $draft): array
    {
        $sections = $draft['sections'] ?? [];
        $facts = $sections['facts'] ?? [];
        $header = $sections['header'] ?? [];
        $senderProfile = SenderProfile::fromDocumentPackage($package);
        $sender = $senderProfile->toArray();
        $recipientType = (string) ($draft['recipient_type'] ?? 'unknown');
        $recipient = (string) ($header['recipient'] ?? $draft['recipient_label'] ?? '[Наименование адресата]');
        $recipientRole = (string) ($header['recipient_type_label'] ?? $this->recipientRoleLabel($recipientType));
        $contractNumber = (string) ($facts['contract_number'] ?? '[номер договора]');
        $services = $this->stringList($facts['services'] ?? ['дополнительные платные услуги']);
        $amount = (string) ($facts['refundable_amount'] ?? '[сумма к возврату]');
        $summary = (string) ($sections['summary'] ?? 'По результатам анализа договора выявлены признаки навязанной дополнительной услуги.');
        $legalPhrases = is_array($draft['legal_phrases'] ?? null) ? $draft['legal_phrases'] : [];
        $recipientMeta = is_array($draft['recipient_meta'] ?? null) ? $draft['recipient_meta'] : [];

        return [
            'template_key' => $this->templateKey(),
            'template_version' => $templateVersion,
            'technical_reference' => $upload->uuid,
            'recipient_type' => $recipientType,
            'delivery_channel' => (string) ($draft['delivery_channel'] ?? 'Через официальный канал для обращений адресата'),
            'pattern_profile' => is_array($draft['pattern_profile'] ?? null) ? $draft['pattern_profile'] : null,
            'legal_phrase_keys' => $this->stringList($legalPhrases['keys'] ?? []),
            'sender_profile' => $sender,
            'parties' => [
                'recipient' => $recipient,
                'recipient_role' => $recipientRole,
                'recipient_legal_address' => isset($recipientMeta['legal_address']) && is_string($recipientMeta['legal_address']) ? $recipientMeta['legal_address'] : null,
                'recipient_requisites' => isset($recipientMeta['requisites']) && is_string($recipientMeta['requisites']) ? $recipientMeta['requisites'] : null,
                'recipient_contact_points' => $this->stringList(is_array($recipientMeta['contact_points'] ?? null) ? $recipientMeta['contact_points'] : []),
                'sender_name' => $sender['name'],
                'sender_contacts' => $sender['contacts'],
                'sender_address' => $sender['address'],
                'sender_identity' => $sender['identity_label'],
                'sender_postal_code' => $sender['postal_code'],
                'sender_document_series' => $sender['document_series'],
                'sender_document_number' => $sender['document_number'],
                'sender_document_issued_at' => $sender['document_issued_at'],
                'sender_document_issued_by' => $sender['document_issued_by'],
            ],
            'delivery_guide' => $this->buildDeliveryGuide($draft),
            'sections' => [
                'subject' => $this->subject($services),
                'title' => $this->title($sections),
                'intro' => $this->buildIntro($contractNumber, $summary, $recipient),
                'circumstances' => $this->buildCircumstances($draft, $contractNumber, $services, $amount),
                'legal_basis' => array_values(array_unique($this->stringList($sections['legal_basis'] ?? []))),
                'legal_arguments' => $this->buildLegalArguments($legalPhrases),
                'request_intro' => $this->buildRequestIntro($legalPhrases),
                'demands' => $this->buildDemands($sections),
                'attachments' => $this->buildAttachments($sections),
                'signing' => [
                    'date_placeholder' => '[дата подачи]',
                    'signature_placeholder' => '____________',
                    'signature_block' => $sender['signature_block'],
                ],
            ],
        ];
    }

    abstract protected function templateKey(): string;

    /**
     * @param  list<string>  $services
     */
    abstract protected function subject(array $services): string;

    /**
     * @param  array<string, mixed>  $sections
     */
    protected function title(array $sections): string
    {
        return mb_strtoupper((string) ($sections['title'] ?? 'об отказе от дополнительной услуги и возврате денежных средств'));
    }

    protected function buildIntro(string $contractNumber, string $summary, string $recipient): string
    {
        return 'Прошу рассмотреть настоящее заявление в связи с заключением договора № '.$contractNumber.'. '.$summary;
    }

    /**
     * @param  array<string, mixed>  $draft
     * @param  list<string>  $services
     * @return list<string>
     */
    protected function buildCircumstances(array $draft, string $contractNumber, array $services, string $amount): array
    {
        $items = [
            'Договор: № '.$contractNumber,
            'Выявленные услуги: '.implode(', ', $services),
            'Ориентировочная сумма возврата: '.$amount,
            'Канал направления обращения: '.(string) ($draft['delivery_channel'] ?? 'официальный канал адресата'),
        ];

        $recipientMeta = is_array($draft['recipient_meta'] ?? null) ? $draft['recipient_meta'] : [];
        if (is_string($recipientMeta['legal_address'] ?? null) && trim($recipientMeta['legal_address']) !== '') {
            $items[] = 'Юридический адрес адресата: '.$recipientMeta['legal_address'];
        }
        if (is_string($recipientMeta['requisites'] ?? null) && trim($recipientMeta['requisites']) !== '') {
            $items[] = 'Реквизиты/идентификаторы адресата: '.$recipientMeta['requisites'];
        }
        $contactPoints = is_array($recipientMeta['contact_points'] ?? null) ? $this->stringList($recipientMeta['contact_points']) : [];
        if ($contactPoints !== []) {
            $items[] = 'Точки направления обращения: '.implode('; ', $contactPoints);
        }

        return $items;
    }

    /**
     * @param  array<string, mixed>  $sections
     * @return list<string>
     */
    protected function buildDemands(array $sections): array
    {
        return array_values(array_unique($this->stringList($sections['demands'] ?? [])));
    }

    /**
     * @param  array<string, mixed>  $legalPhrases
     * @return list<string>
     */
    protected function buildLegalArguments(array $legalPhrases): array
    {
        $blocks = $legalPhrases['blocks'] ?? [];
        $items = [];

        foreach ($blocks as $block) {
            if (! is_array($block)) {
                continue;
            }

            $text = $block['text'] ?? null;

            if (is_string($text) && trim($text) !== '') {
                $items[] = trim($text);
            }
        }

        return array_values(array_unique($items));
    }

    /**
     * @param  array<string, mixed>  $legalPhrases
     */
    protected function buildRequestIntro(array $legalPhrases): string
    {
        $closingIntro = $legalPhrases['closing_intro'] ?? null;

        if (is_string($closingIntro) && trim($closingIntro) !== '') {
            return trim($closingIntro);
        }

        return 'На основании изложенного, прошу:';
    }

    /**
     * @param  array<string, mixed>  $sections
     * @return list<string>
     */
    protected function buildAttachments(array $sections): array
    {
        return array_values(array_unique($this->stringList($sections['attachments'] ?? [])));
    }

    /**
     * @param  array<string, mixed>  $draft
     * @return array{
     *     title:string,
     *     intro:string,
     *     channel_summary:string,
     *     where_to_send:list<string>,
     *     what_to_attach:list<string>,
     *     what_to_duplicate:list<string>
     * }
     */
    protected function buildDeliveryGuide(array $draft): array
    {
        $actions = is_array($draft['delivery_actions'] ?? null) ? $draft['delivery_actions'] : [];
        $sections = is_array($draft['sections'] ?? null) ? $draft['sections'] : [];

        return [
            'title' => 'Как отправить заявление',
            'intro' => 'Перед отправкой проверьте каналы обращения, перечень приложений и необходимость дублирования уведомления.',
            'channel_summary' => is_string($actions['channel_summary'] ?? null) && trim($actions['channel_summary']) !== ''
                ? trim($actions['channel_summary'])
                : (string) ($draft['delivery_channel'] ?? 'Через официальный канал адресата'),
            'where_to_send' => $this->stringList(is_array($actions['where_to_send'] ?? null) ? $actions['where_to_send'] : []),
            'what_to_attach' => ($this->stringList(is_array($actions['what_to_attach'] ?? null) ? $actions['what_to_attach'] : [])) !== []
                ? $this->stringList(is_array($actions['what_to_attach'] ?? null) ? $actions['what_to_attach'] : [])
                : $this->stringList(is_array($sections['attachments'] ?? null) ? $sections['attachments'] : []),
            'what_to_duplicate' => $this->stringList(is_array($actions['what_to_duplicate'] ?? null) ? $actions['what_to_duplicate'] : []),
        ];
    }

    protected function recipientRoleLabel(string $recipientType): string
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
     * @param  array<int, mixed>  $items
     * @return list<string>
     */
    protected function stringList(array $items): array
    {
        return array_values(array_filter($items, static fn ($item): bool => is_string($item) && trim($item) !== ''));
    }
}
