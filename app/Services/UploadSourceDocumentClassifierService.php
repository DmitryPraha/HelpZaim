<?php

namespace App\Services;

class UploadSourceDocumentClassifierService
{
    /**
     * @return 'loan_contract'|'mortgage_contract'|'credit_contract'|'additional_services_statement'|'insurance_policy'|'insurance_application'|'insurance_kid'|'insurance_claim'|'software_license'|'service_certificate'|'medical_service_application'|'legal_service_application'|'payment_receipt'|'receipt'|'personal_data_doc'|'screen_or_account_summary'|'rejection_form'|'unknown'
     */
    public function classifyDocumentType(?string $originalName, ?string $roleKey = null): string
    {
        $name = mb_strtolower(trim((string) $originalName));
        $stem = pathinfo($name, PATHINFO_FILENAME);
        $role = mb_strtolower(trim((string) $roleKey));
        $haystack = trim($role.' '.$name);

        if ($haystack === '') {
            return 'unknown';
        }

        if (
            str_contains($haystack, 'претенз')
            || str_contains($haystack, 'отказ')
            || str_contains($haystack, 'расторжен')
            || str_contains($haystack, 'rejection')
        ) {
            return str_contains($haystack, 'страх')
                ? 'insurance_claim'
                : 'rejection_form';
        }

        if (
            str_contains($haystack, 'screen')
            || str_contains($haystack, 'скрин')
            || str_contains($haystack, 'личн')
            || str_contains($haystack, 'истори')
            || str_contains($haystack, 'кабинет')
        ) {
            return 'screen_or_account_summary';
        }

        if (
            str_contains($haystack, 'выписк')
            || str_contains($haystack, 'чек')
            || str_contains($haystack, 'квитанц')
            || str_contains($haystack, 'списан')
            || str_contains($haystack, 'payment_receipt')
            || str_contains($haystack, 'payment_proof')
            || str_contains($haystack, 'пополнен')
        ) {
            if (
                str_contains($haystack, 'payment_receipt')
                || str_contains($haystack, 'payment_proof')
                || str_contains($haystack, 'подтверждение платежа')
            ) {
                return 'payment_receipt';
            }

            return 'receipt';
        }

        if (
            str_contains($haystack, 'ключевой информационный документ')
            || str_contains($haystack, 'insurance_kid')
            || str_contains($haystack, 'кид')
            || preg_match('/(?:^|[\s_-])kid(?:[\s._-]|$)/u', $haystack) === 1
        ) {
            return 'insurance_kid';
        }

        if (
            str_contains($haystack, 'insurance_application')
            || str_contains($haystack, 'заявление о включении в договор страхования')
            || str_contains($haystack, 'заявление на страхование')
            || str_contains($haystack, 'добровольное оформление дополнительной услуги')
        ) {
            return 'insurance_application';
        }

        if (
            (
                str_contains($haystack, 'insurance_document')
                || str_contains($haystack, 'полис')
                || str_contains($haystack, 'policy')
                || str_contains($haystack, 'kid')
                || str_contains($haystack, 'кид')
                || str_contains($haystack, 'strahov')
                || str_contains($haystack, 'страховщик')
                || str_contains($haystack, 'страх')
            )
            && ! str_contains($haystack, 'add_services_application')
            && ! str_contains($haystack, 'additional_service')
            && ! str_contains($haystack, 'additional-service')
        ) {
            return 'insurance_policy';
        }

        if (
            str_contains($haystack, 'заявление на оказание дистанционных информационных услуг медицинского характера')
            || str_contains($haystack, 'medical_service_application')
            || (
                (
                    str_contains($haystack, 'телемед')
                    || str_contains($haystack, 'онлайн-доктор')
                    || str_contains($haystack, 'электронный доктор')
                )
                && (
                    str_contains($haystack, 'заявлен')
                    || str_contains($haystack, 'оферт')
                    || str_contains($haystack, 'application')
                )
            )
        ) {
            return 'medical_service_application';
        }

        if (
            str_contains($haystack, 'legal_service_application')
            || str_contains($haystack, 'заявление на получение консультационно-юридических услуг')
            || (
                str_contains($haystack, 'консультационно-юридических услуг')
                && (
                    str_contains($haystack, 'заявлен')
                    || str_contains($haystack, 'оферт')
                    || str_contains($haystack, 'application')
                )
            )
        ) {
            return 'legal_service_application';
        }

        if (
            str_contains($haystack, 'сертификат')
            || str_contains($haystack, 'certificate')
        ) {
            return 'service_certificate';
        }

        if (
            str_contains($haystack, 'лиценз')
            || str_contains($haystack, 'license')
            || str_contains($haystack, 'лицензионный ключ')
            || str_contains($haystack, 'cashmed')
            || str_contains($haystack, 'vitamed')
            || str_contains($haystack, 'витамед')
            || str_contains($haystack, 'click-it')
            || str_contains($haystack, 'klik-it')
            || str_contains($haystack, 'clickservice')
            || str_contains($haystack, 'клик it')
            || str_contains($haystack, 'velstar')
            || str_contains($haystack, 'ключ')
        ) {
            return 'software_license';
        }

        if (
            str_contains($haystack, 'паспорт')
            || str_contains($haystack, 'персональн')
            || str_contains($haystack, 'personal_data')
        ) {
            return 'personal_data_doc';
        }

        if (
            str_contains($haystack, 'add_services_application')
            || str_contains($haystack, 'additional_service')
            || str_contains($haystack, 'additional-service')
            || str_contains($haystack, 'заявление о предоставлении дополнительных услуг')
            || str_contains($haystack, 'заявление на подключение услуг')
            || str_contains($haystack, 'подключение платных услуг')
            || str_contains($haystack, 'дополнительные услуги')
        ) {
            return 'additional_services_statement';
        }

        if (
            str_contains($haystack, 'mortgage_contract')
            || str_contains($haystack, 'ипотек')
            || str_contains($haystack, 'закладн')
            || str_contains($haystack, 'предмет ипотеки')
        ) {
            return 'mortgage_contract';
        }

        if (
            str_contains($haystack, 'credit_contract')
            || str_contains($haystack, 'договор кредита')
            || str_contains($haystack, 'договор потребительского кредита')
            || str_contains($haystack, 'потребительского кредита')
            || str_contains($haystack, 'лимит кредитования')
            || str_contains($haystack, 'кредитная карта')
        ) {
            return 'credit_contract';
        }

        if (
            str_contains($haystack, 'contract_document')
            || str_contains($haystack, 'dogovor')
            || str_contains($haystack, 'contract')
            || str_contains($haystack, 'договор')
            || str_contains($haystack, 'индивидуальн')
            || str_contains($haystack, 'услов')
            || str_contains($haystack, 'кредит')
            || str_contains($haystack, 'займ')
            || preg_match('/^\d{5,}(?:[_-]\d{1,3})+$/u', $stem) === 1
            || preg_match('/^\d{5,}(?:\s+\d{1,3})+$/u', $stem) === 1
        ) {
            return 'loan_contract';
        }

        return 'unknown';
    }

    /**
     * @return array{role_key:string,role_label:string,sort_order:int}
     */
    public function classify(string $originalName): array
    {
        $name = mb_strtolower(trim($originalName));
        $stem = pathinfo($name, PATHINFO_FILENAME);

        if ($name === '') {
            return $this->other();
        }

        if (str_contains($name, 'iups') || str_contains($name, 'ипотек') || str_contains($name, 'mortgage')) {
            return [
                'role_key' => 'mortgage_contract',
                'role_label' => 'Договор ипотеки',
                'sort_order' => 10,
            ];
        }

        if (
            str_contains($name, 'dips')
            || str_contains($name, 'additional_service')
            || str_contains($name, 'additional-service')
            || str_contains($name, 'заявление о предоставлении дополнительных услуг')
            || str_contains($name, 'дополнительные услуги')
            || preg_match('/доп(?:олнительн(?:ые|ая|ого)?)?.{0,18}услуг/u', $name) === 1
        ) {
            return [
                'role_key' => 'add_services_application',
                'role_label' => 'Заявление или документ по допуслугам',
                'sort_order' => 20,
            ];
        }

        if (
            str_contains($name, 'выписк')
            || str_contains($name, 'чек')
            || str_contains($name, 'квитанц')
            || str_contains($name, 'списан')
            || str_contains($name, 'receipt')
            || str_contains($name, 'statement')
            || str_contains($name, 'payment')
        ) {
            return [
                'role_key' => 'payment_proof',
                'role_label' => 'Выписка или подтверждение платежа',
                'sort_order' => 50,
            ];
        }

        if (
            str_contains($name, 'уведомлен')
            || str_contains($name, 'полис')
            || str_contains($name, 'страх')
            || str_contains($name, 'polis')
            || str_contains($name, 'policy')
            || str_contains($name, 'insurance')
            || str_contains($name, 'защитник')
            || str_contains($name, 'забота')
            || str_contains($name, 'здоров')
        ) {
            return [
                'role_key' => 'insurance_document',
                'role_label' => 'Полис или страховой документ',
                'sort_order' => 40,
            ];
        }

        if (
            str_contains($name, 'dogovor')
            || str_contains($name, 'contract')
            || str_contains($name, 'договор')
            || str_contains($name, 'индивидуальн')
            || str_contains($name, 'услов')
            || str_contains($name, 'кредит')
            || str_contains($name, 'займ')
            || preg_match('/^\d{5,}(?:[_-]\d{1,3})+$/u', $stem) === 1
            || preg_match('/^\d{5,}(?:\s+\d{1,3})+$/u', $stem) === 1
        ) {
            return [
                'role_key' => 'contract_document',
                'role_label' => 'Договор',
                'sort_order' => 30,
            ];
        }

        return $this->other();
    }

    /**
     * @return array{role_key:string,role_label:string,sort_order:int}
     */
    private function other(): array
    {
        return [
            'role_key' => 'document_other',
            'role_label' => 'Документ',
            'sort_order' => 90,
        ];
    }
}
