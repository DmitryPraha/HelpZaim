<?php

namespace Tests\Unit;

use App\Services\UploadSourceDocumentClassifierService;
use Tests\TestCase;

class UploadSourceDocumentClassifierServiceTest extends TestCase
{
    public function test_it_classifies_numeric_contract_bundle_parts_as_contract_documents(): void
    {
        $service = new UploadSourceDocumentClassifierService();

        $classified = $service->classify('38705486_1.pdf');
        $type = $service->classifyDocumentType('38705486_1.pdf', $classified['role_key']);

        $this->assertSame('contract_document', $classified['role_key']);
        $this->assertSame('loan_contract', $type);
    }

    public function test_it_classifies_additional_service_policy_as_additional_services_statement(): void
    {
        $service = new UploadSourceDocumentClassifierService();

        $classified = $service->classify('38705486_additional_service_policy.pdf');
        $type = $service->classifyDocumentType('38705486_additional_service_policy.pdf', $classified['role_key']);

        $this->assertSame('add_services_application', $classified['role_key']);
        $this->assertSame('additional_services_statement', $type);
    }

    public function test_it_routes_license_brands_to_software_license_without_generic_statement_fallback(): void
    {
        $service = new UploadSourceDocumentClassifierService();

        $this->assertSame('software_license', $service->classifyDocumentType('vitamed-offer.pdf', 'document_other'));
        $this->assertSame('software_license', $service->classifyDocumentType('klik-it-license.pdf', 'document_other'));
    }

    public function test_it_routes_kid_and_insurance_files_to_specific_insurance_types(): void
    {
        $service = new UploadSourceDocumentClassifierService();

        $this->assertSame('insurance_kid', $service->classifyDocumentType('kid-strahovanie.pdf', 'document_other'));
        $this->assertSame('insurance_policy', $service->classifyDocumentType('strahovshchik-polis.pdf', 'document_other'));
    }

    public function test_it_routes_extended_document_families_without_overwriting_existing_types(): void
    {
        $service = new UploadSourceDocumentClassifierService();

        $this->assertSame('mortgage_contract', $service->classifyDocumentType('ipoteka-individualnye-usloviya.pdf', 'mortgage_contract'));
        $this->assertSame('credit_contract', $service->classifyDocumentType('consumer-credit.pdf', 'credit_contract'));
        $this->assertSame('medical_service_application', $service->classifyDocumentType('заявление телемедицина.pdf', 'document_other'));
        $this->assertSame('legal_service_application', $service->classifyDocumentType('legal-service-application.pdf', 'legal_service_application'));
        $this->assertSame('payment_receipt', $service->classifyDocumentType('payment_receipt.pdf', 'payment_receipt'));
    }
}
