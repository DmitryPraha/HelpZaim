<?php

namespace App\Services\StatementTemplates;

interface StatementTemplateInterface
{
    /**
     * @param  array{
     *     recipient:string,
     *     contract_number:string,
     *     refundable_amount:string,
     *     services:list<string>,
     *     legal_basis:list<string>,
     *     summary:string,
     *     delivery_channel:string
     * }  $context
     * @return array{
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
     * }
     */
    public function build(string $technicalReference, array $context): array;
}
