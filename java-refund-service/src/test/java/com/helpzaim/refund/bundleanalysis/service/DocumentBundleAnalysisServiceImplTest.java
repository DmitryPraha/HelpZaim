package com.helpzaim.refund.bundleanalysis.service;

import com.fasterxml.jackson.databind.ObjectMapper;
import com.helpzaim.refund.bundleanalysis.model.BundleAnalysisResult;
import com.helpzaim.refund.bundleanalysis.model.BundleDocumentInput;
import com.helpzaim.refund.bundleanalysis.model.BundleDocumentType;
import com.helpzaim.refund.bundleanalysis.service.impl.DocumentBundleAnalysisServiceImpl;
import com.helpzaim.refund.common.enums.AnalysisSource;
import com.helpzaim.refund.contractanalysis.service.ContractFieldExtractor;
import com.helpzaim.refund.contractanalysis.service.DocumentTypeClassifier;
import com.helpzaim.refund.contractanalysis.service.impl.ContractFieldExtractorImpl;
import com.helpzaim.refund.contractanalysis.service.impl.DocumentTypeClassifierImpl;
import com.helpzaim.refund.textextraction.model.ExtractionResult;
import com.helpzaim.refund.textextraction.service.TextExtractionService;
import org.junit.jupiter.api.Test;

import java.math.BigDecimal;
import java.math.RoundingMode;
import java.util.List;
import java.util.Map;

import static org.junit.jupiter.api.Assertions.assertEquals;
import static org.junit.jupiter.api.Assertions.assertFalse;
import static org.junit.jupiter.api.Assertions.assertNotNull;
import static org.junit.jupiter.api.Assertions.assertSame;
import static org.junit.jupiter.api.Assertions.assertTrue;

class DocumentBundleAnalysisServiceImplTest {

    @Test
    void test_it_returns_zero_when_only_loan_contract_without_services_is_uploaded() {
        String contractPath = "/virtual/case-1/loan-contract.pdf";
        DocumentBundleAnalysisService service = makeService(Map.of(
                contractPath,
                extraction("""
                        Индивидуальные условия договора потребительского займа № 38705486-1 от 01.03.2026.
                        Заемщик: Иванов Иван Иванович.
                        Кредитор: ООО МКК «ЛУНА».
                        Сумма займа: 15000 рублей.
                        Общая сумма платежей заемщика: 29058.63 рублей.
                        п.15 Не применимо.
                        """)
        ));

        BundleAnalysisResult result = service.analyze(List.of(
                document(contractPath, "loan-contract.pdf", "contract_document", "application/pdf")
        ));

        assertTrue(result.loanContractFound());
        assertEquals(0, result.totals().strictRefundAmount());
        assertEquals(0, result.totals().maxPossibleRefundAmount());
        assertTrue(result.servicesFound().isEmpty());
        assertEquals("high", result.confidenceLevel().wireValue());
        assertTrue(result.explanation().stream().anyMatch(item -> item.contains("дополнительные услуги не подтверждены")));
        assertTrue(result.amountCandidates().stream().anyMatch(item -> item.normalizedValue() != null && item.normalizedValue() == 15000));
        assertTrue(result.amountCandidates().stream().anyMatch(item -> item.normalizedValue() != null && item.normalizedValue() == 29058));
        assertFalse(result.amountCandidates().stream().anyMatch(item -> item.refundableCandidate() && item.normalizedValue() != null && item.normalizedValue() >= 15000));
    }

    @Test
    void test_it_uses_single_linked_license_amount_instead_of_full_repayment_amount() {
        String contractPath = "/virtual/case-2/loan-contract.pdf";
        String licensePath = "/virtual/case-2/velstar-license.pdf";
        DocumentBundleAnalysisService service = makeService(Map.of(
                contractPath,
                extraction("""
                        Индивидуальные условия договора потребительского займа № 38705486-1 от 01.03.2026.
                        Заемщик: Иванов Иван Иванович.
                        Кредитор: ООО МКК «ЛУНА».
                        Сумма займа: 15000 рублей.
                        Общая сумма платежей заемщика: 29058.63 рублей.
                        п.15 Не применимо.
                        """),
                licensePath,
                extraction("""
                        Сертификат Velstar VIP.
                        Клиент: Иванов Иван Иванович.
                        Договор № 38705486.
                        Стоимость лицензии: 8991 руб.
                        """)
        ));

        BundleAnalysisResult result = service.analyze(List.of(
                document(contractPath, "loan-contract.pdf", "contract_document", "application/pdf"),
                document(licensePath, "velstar-license.pdf", "document_other", "application/pdf")
        ));

        assertEquals(8991, result.totals().strictRefundAmount());
        assertEquals(8991, result.totals().maxPossibleRefundAmount());
        assertEquals(1, result.servicesFound().size());
        assertEquals("software", result.servicesFound().get(0).type());
        assertEquals("software_license", result.servicesFound().get(0).sourceDocumentType().wireValue());
        assertTrue(result.explanation().stream().anyMatch(item -> item.contains("лицензиях") || item.contains("сертификатах")));
        assertTrue(result.explanation().stream().anyMatch(item -> item.contains("отдельную плату не указаны")));
        assertFalse(result.manualReviewRequired());
    }

    @Test
    void test_it_sums_two_linked_licenses_into_bundle_total() {
        String contractPath = "/virtual/case-3/loan-contract.pdf";
        String vipPath = "/virtual/case-3/velstar-vip.pdf";
        String standardPath = "/virtual/case-3/standard-license.pdf";
        DocumentBundleAnalysisService service = makeService(Map.of(
                contractPath,
                extraction("""
                        Индивидуальные условия договора потребительского займа № 38705486-4 от 01.03.2026.
                        Заемщик: Иванов Иван Иванович.
                        Кредитор: ООО МКК «ЛУНА».
                        Сумма займа: 13985 рублей.
                        Общая сумма платежей заемщика: 27092.32 рублей.
                        п.15 Не применимо.
                        """),
                vipPath,
                extraction("""
                        Сертификат Velstar VIP.
                        Клиент: Иванов Иван Иванович.
                        Договор № 38705486.
                        Стоимость лицензии: 8991 руб.
                        """),
                standardPath,
                extraction("""
                        Лицензия на дополнительный пакет Стандарт.
                        Клиент: Иванов Иван Иванович.
                        Договор № 38705486.
                        Стоимость лицензии: 5994 руб.
                        """)
        ));

        BundleAnalysisResult result = service.analyze(List.of(
                document(contractPath, "loan-contract.pdf", "contract_document", "application/pdf"),
                document(vipPath, "velstar-vip.pdf", "document_other", "application/pdf"),
                document(standardPath, "standard-license.pdf", "document_other", "application/pdf")
        ));

        assertEquals(14985, result.totals().strictRefundAmount());
        assertEquals(14985, result.totals().maxPossibleRefundAmount());
        assertEquals(2, result.servicesFound().size());
        assertTrue(result.explanation().stream().anyMatch(item -> item.contains("нескольких документов")));
    }

    @Test
    void test_it_blocks_false_large_loan_amounts_from_refund_totals() {
        String contractPath = "/virtual/case-4/loan-contract.pdf";
        DocumentBundleAnalysisService service = makeService(Map.of(
                contractPath,
                extraction("""
                        Договор займа № 26288-001 от 05.02.2026.
                        Заемщик: Петров Петр Петрович.
                        Кредитор: ООО МКК «Финафор».
                        Сумма займа: 26288 рублей.
                        Полная стоимость кредита: 36500 рублей.
                        Общая сумма платежей заемщика: 27092.32 рублей.
                        Ежемесячный платеж: 4200 рублей.
                        Дополнительные услуги отсутствуют.
                        """)
        ));

        BundleAnalysisResult result = service.analyze(List.of(
                document(contractPath, "loan-contract.pdf", "contract_document", "application/pdf")
        ));

        assertEquals(0, result.totals().strictRefundAmount());
        assertEquals(0, result.totals().maxPossibleRefundAmount());
        assertTrue(result.servicesFound().isEmpty());
        assertTrue(result.explanation().stream().anyMatch(item -> item.contains("исключены из расчета")));
        assertTrue(result.amountCandidates().stream().noneMatch(item -> item.refundableCandidate() && item.normalizedValue() != null && item.normalizedValue() >= 26288));
    }

    @Test
    void test_it_extracts_service_fee_from_image_based_ocr_document() {
        String contractPath = "/virtual/case-5/loan-contract.pdf";
        String imagePath = "/virtual/case-5/license-scan.png";
        DocumentBundleAnalysisService service = makeService(Map.of(
                contractPath,
                extraction("""
                        Индивидуальные условия договора потребительского займа № 51553721-1 от 23.03.2026.
                        Заемщик: Власова Анастасия Ивановна.
                        Кредитор: ООО МКК «Финафор».
                        Сумма займа: 15000 рублей.
                        п.15 Не применимо.
                        """),
                imagePath,
                extraction("""
                        Сертификат.
                        Velstar VIP.
                        Клиент: Власова Анастасия Ивановна.
                        Договор № 51553721.
                        Стоимость: 8991 руб.
                        """, AnalysisSource.OCR, 0.83d)
        ));

        BundleAnalysisResult result = service.analyze(List.of(
                document(contractPath, "loan-contract.pdf", "contract_document", "application/pdf"),
                document(imagePath, "license-scan.png", "document_other", "image/png")
        ));

        assertEquals(8991, result.totals().strictRefundAmount());
        assertTrue(result.matchedDocuments().stream().anyMatch(item ->
                item.documentType() == BundleDocumentType.SOFTWARE_LICENSE
                        && item.ocrUsed()
                        && item.imageBased()
        ));
    }

    @Test
    void test_it_builds_single_bundle_payload_with_structured_refund_analysis_json() {
        String contractPath = "/virtual/case-6/loan-contract.pdf";
        String licensePath = "/virtual/case-6/velstar-license.pdf";
        DocumentBundleAnalysisService service = makeService(Map.of(
                contractPath,
                extraction("""
                        Индивидуальные условия договора потребительского займа № 60000001-1 от 01.04.2026.
                        Заемщик: Сидоров Сидор Сидорович.
                        Кредитор: ООО МКК «ЛУНА».
                        Сумма займа: 15000 рублей.
                        Общая сумма платежей заемщика: 29058.63 рублей.
                        п.15 Не применимо.
                        """),
                licensePath,
                extraction("""
                        Сертификат Velstar VIP.
                        Клиент: Сидоров Сидор Сидорович.
                        Договор № 60000001.
                        Стоимость лицензии: 8991 руб.
                        """)
        ));

        BundleAnalysisResult result = service.analyze(List.of(
                document(contractPath, "loan-contract.pdf", "contract_document", "application/pdf"),
                document(licensePath, "velstar-license.pdf", "document_other", "application/pdf")
        ));
        Map<String, Object> payload = service.toPayload(result);

        assertEquals(8991, ((Number) ((Map<?, ?>) payload.get("totals")).get("strictRefundAmount")).intValue());
        assertTrue(payload.containsKey("refund_analysis"));
        assertTrue(payload.containsKey("services_found"));
        assertEquals("loan_bundle_analysis", payload.get("document_type"));
        assertEquals("high", payload.get("confidence_level"));
    }

    @Test
    void test_it_keeps_disputed_ocr_document_out_of_strict_total_and_flags_manual_review() {
        String contractPath = "/virtual/case-7/loan-contract.pdf";
        String disputedPath = "/virtual/case-7/disputed-license.png";
        DocumentBundleAnalysisService service = makeService(Map.of(
                contractPath,
                extraction("""
                        Индивидуальные условия договора потребительского займа № 70000001-1 от 01.04.2026.
                        Заемщик: Иванов Иван Иванович.
                        Кредитор: ООО МКК «ЛУНА».
                        Сумма займа: 15000 рублей.
                        п.15 Не применимо.
                        """),
                disputedPath,
                extraction("""
                        Сертификат Velstar VIP.
                        Стоимость: 8991 руб.
                        """, AnalysisSource.OCR, 0.61d)
        ));

        BundleAnalysisResult result = service.analyze(List.of(
                document(contractPath, "loan-contract.pdf", "contract_document", "application/pdf"),
                document(disputedPath, "disputed-license.png", "document_other", "image/png")
        ));

        assertEquals(0, result.totals().strictRefundAmount());
        assertEquals(8991, result.totals().maxPossibleRefundAmount());
        assertTrue(result.manualReviewRequired());
        assertTrue(result.warnings().stream().anyMatch(item -> item.contains("спорной связью")));
    }

    @Test
    void test_it_continues_bundle_analysis_when_point_15_is_not_applicable_but_license_exists() {
        String contractPath = "/virtual/case-8/loan-contract.pdf";
        String licensePath = "/virtual/case-8/vitamed-license.pdf";
        DocumentBundleAnalysisService service = makeService(Map.of(
                contractPath,
                extraction("""
                        Индивидуальные условия договора потребительского займа № 80000001-1 от 05.04.2026.
                        Заемщик: Майорова Полина Александровна.
                        Кредитор: ООО МКК «Академическая».
                        Сумма займа: 15000 рублей.
                        Общая сумма платежей заемщика: 29058.63 рублей.
                        п.15 Не применимо.
                        """),
                licensePath,
                extraction("""
                        Сертификат доступа к сервису ВитаМед.
                        Клиент: Майорова Полина Александровна.
                        Договор № 80000001.
                        Стоимость лицензионного ключа: 6800 руб.
                        """)
        ));

        BundleAnalysisResult result = service.analyze(List.of(
                document(contractPath, "loan-contract.pdf", "contract_document", "application/pdf"),
                document(licensePath, "vitamed-license.pdf", "document_other", "application/pdf")
        ));

        assertEquals(6800, result.totals().strictRefundAmount());
        assertTrue(result.explanation().stream().anyMatch(item -> item.contains("отдельную плату не указаны")));
        assertTrue(result.servicesFound().stream().anyMatch(item -> "software".equals(item.type())));
    }

    @Test
    void test_it_handles_mixed_ocr_bundle_with_passport_and_phone_without_number_format_failure() {
        String contractPath = "/virtual/case-8b/loan-contract.pdf";
        String mixedPath = "/virtual/case-8b/mixed-ocr-license.png";
        DocumentBundleAnalysisService service = makeService(Map.of(
                contractPath,
                extraction("""
                        Индивидуальные условия договора потребительского займа № 81000001-1 от 05.04.2026.
                        Заемщик: Майорова Полина Александровна.
                        Кредитор: ООО МКК «Академическая».
                        Сумма займа: 15000 рублей.
                        п.15 Не применимо.
                        """),
                mixedPath,
                extraction("""
                        Сертификат доступа к сервису ВитаМед.
                        Паспорт: 7125000135.
                        Телефон: 79829161077.
                        Договор № 81000001.
                        Стоимость лицензионного ключа: 5994 руб.
                        """, AnalysisSource.OCR, 0.87d)
        ));

        BundleAnalysisResult result = service.analyze(List.of(
                document(contractPath, "loan-contract.pdf", "contract_document", "application/pdf"),
                document(mixedPath, "mixed-ocr-license.png", "document_other", "image/png")
        ));

        assertEquals(5994, result.totals().strictRefundAmount());
        assertEquals(5994, result.totals().maxPossibleRefundAmount());
        assertTrue(result.amountCandidates().stream().noneMatch(item ->
                item.rawValue() != null && (
                        item.rawValue().contains("7125000135") || item.rawValue().contains("79829161077")
                )
        ));
        assertTrue(result.warnings().stream().anyMatch(item -> item.contains("цифровых идентификаторов")));
    }

    @Test
    void test_it_keeps_plain_ecofinance_contract_without_services_at_zero_even_with_refusal_wording() {
        String contractPath = "/virtual/case-8c/ecofinance-loan.pdf";
        DocumentBundleAnalysisService service = makeService(Map.of(
                contractPath,
                extraction("""
                        Индивидуальные условия договора потребительского займа.
                        ООО МФК «Экофинанс»
                        включено в государственный реестр микрофинансовых организаций 13.05.2015.
                        Заемщик уведомлен о праве отказаться от дополнительных услуг.
                        Сумма займа: 41000 рублей.
                        Общая сумма платежей заемщика: 35504 рублей.
                        Ежемесячный доход: 15000 рублей.
                        Дополнительные услуги не подключались.
                        """)
        ));

        BundleAnalysisResult result = service.analyze(List.of(
                document(contractPath, "ecofinance-loan.pdf", "contract_document", "application/pdf")
        ));

        assertTrue(result.loanContractFound());
        assertEquals(0, result.totals().strictRefundAmount());
        assertEquals(0, result.totals().maxPossibleRefundAmount());
        assertTrue(result.servicesFound().isEmpty());
        assertFalse(result.amountCandidates().stream().anyMatch(item ->
                item.refundableCandidate() && item.normalizedValue() != null && item.normalizedValue() >= 1000
        ));
    }

    @Test
    void test_it_extracts_online_doctor_license_price_from_moneyman_offer() {
        String contractPath = "/virtual/case-8d/moneyman-loan.pdf";
        String offerPath = "/virtual/case-8d/online-doctor-offer.pdf";
        DocumentBundleAnalysisService service = makeService(Map.of(
                contractPath,
                extraction("""
                        Индивидуальные условия договора потребительского займа № 34212581 от 21.03.2026.
                        Заемщик: Иванов Иван Иванович.
                        Кредитор: ООО МФК «Мани Мен».
                        Сумма займа: 15000 рублей.
                        """),
                offerPath,
                extraction("""
                        Оферта о заключении сублицензионного договора.
                        Лицензиар — ООО "Сириус".
                        Лицензиат – ООО МФК «Мани Мен».
                        Приложение № 1 к Оферте о заключении сублицензионного договора.
                        Стоимость предоставления права использования Программы.
                        ПЭВМ «Программно-аппаратный комплекс «Электронный доктор».
                        1390.00
                        Количество токенов: 13600 шт.
                        """)
        ));

        BundleAnalysisResult result = service.analyze(List.of(
                document(contractPath, "moneyman-loan.pdf", "contract_document", "application/pdf"),
                document(offerPath, "online-doctor-offer.pdf", "document_other", "application/pdf")
        ));

        assertEquals(1390, result.totals().strictRefundAmount());
        assertEquals(1390, result.totals().maxPossibleRefundAmount());
        assertTrue(result.servicesFound().stream().anyMatch(item ->
                "software".equals(item.type()) || "medical".equals(item.type())
        ));
        assertTrue(result.amountCandidates().stream().noneMatch(item ->
                item.rawValue() != null && item.rawValue().contains("13600")
        ));
    }

    @Test
    void test_it_sums_multiple_service_amounts_from_single_additional_services_statement() {
        String contractPath = "/virtual/case-8e/finafor-loan.pdf";
        String statementPath = "/virtual/case-8e/finafor-services.pdf";
        DocumentBundleAnalysisService service = makeService(Map.of(
                contractPath,
                extraction("""
                        Индивидуальные условия договора потребительского займа № 51553721 от 23.03.2026.
                        Заемщик: Власова Анастасия Ивановна.
                        Кредитор: ООО МКК «Финафор».
                        Сумма займа: 15000 рублей.
                        """),
                statementPath,
                extraction("""
                        Заявление о предоставлении дополнительных услуг.
                        ООО МКК «Финафор».
                        Стоимость страховой услуги: 5000 рублей.
                        Стоимость услуги: 200 рублей 0 копеек.
                        """)
        ));

        BundleAnalysisResult result = service.analyze(List.of(
                document(contractPath, "finafor-loan.pdf", "contract_document", "application/pdf"),
                document(statementPath, "finafor-services.pdf", "document_other", "application/pdf")
        ));

        assertEquals(5200, result.totals().strictRefundAmount());
        assertEquals(5200, result.totals().maxPossibleRefundAmount());
        assertEquals(2, result.servicesFound().size());
    }

    @Test
    void test_it_uses_additional_services_statement_as_primary_price_source_for_bundle() {
        String contractPath = "/virtual/case-8f/loan-contract.pdf";
        String statementPath = "/virtual/case-8f/services-statement.pdf";
        String duplicatePolicyPath = "/virtual/case-8f/telemedicine-policy.pdf";
        DocumentBundleAnalysisService service = makeService(Map.of(
                contractPath,
                extraction("""
                        Индивидуальные условия договора потребительского займа № 51553721-1 от 23.03.2026.
                        Заемщик: Власова Анастасия Ивановна.
                        Кредитор: ООО МКК «Финафор».
                        Сумма займа: 3000 рублей.
                        Полная стоимость займа: 720 рублей.
                        Страховая сумма: 15000 рублей.
                        п.15 Не применимо.
                        """),
                statementPath,
                extraction("""
                        Заявление о предоставлении дополнительных услуг.
                        Клиент: Власова Анастасия Ивановна.
                        Договор № 51553721.
                        Стоимость составляет 500 рублей по программе страхования.
                        Стоимость составляет 500 рублей по программе коллективного страхования.
                        Стоимость составляет 1900 рублей согласно Тарифу "Телемедицина".
                        Стоимость составляет 1800 рублей согласно Тарифному плану "Юрист Лайт".
                        """),
                duplicatePolicyPath,
                extraction("""
                        Сертификат Телемедицина.
                        Договор № 51553721.
                        Стоимость услуги: 1900 руб.
                        Страховая сумма: 15000 руб.
                        """)
        ));

        BundleAnalysisResult result = service.analyze(List.of(
                document(contractPath, "loan-contract.pdf", "contract_document", "application/pdf"),
                document(statementPath, "services-statement.pdf", "add_services_application", "application/pdf"),
                document(duplicatePolicyPath, "telemedicine-policy.pdf", "document_other", "application/pdf")
        ));

        assertEquals(4700, result.totals().strictRefundAmount());
        assertEquals(4700, result.totals().maxPossibleRefundAmount());
        assertEquals(4, result.servicesFound().size());
        assertTrue(result.explanation().stream().anyMatch(item -> item.contains("заявления о дополнительных услугах")));
        assertFalse(result.servicesFound().stream().anyMatch(item -> item.amount() == 15000));
    }

    @Test
    void test_it_returns_stable_result_for_same_bundle_when_reprocessed_without_changes() {
        String contractPath = "/virtual/case-9/loan-contract.pdf";
        String licensePath = "/virtual/case-9/velstar-license.pdf";
        DocumentBundleAnalysisService service = makeService(Map.of(
                contractPath,
                extraction("""
                        Индивидуальные условия договора потребительского займа № 90000001-1 от 05.04.2026.
                        Заемщик: Иванов Иван Иванович.
                        Кредитор: ООО МКК «ЛУНА».
                        Сумма займа: 15000 рублей.
                        п.15 Не применимо.
                        """),
                licensePath,
                extraction("""
                        Сертификат Velstar VIP.
                        Клиент: Иванов Иван Иванович.
                        Договор № 90000001.
                        Стоимость лицензии: 8991 руб.
                        """)
        ));
        List<BundleDocumentInput> documents = List.of(
                document(contractPath, "loan-contract.pdf", "contract_document", "application/pdf"),
                document(licensePath, "velstar-license.pdf", "document_other", "application/pdf")
        );

        BundleAnalysisResult first = service.analyze(documents);
        BundleAnalysisResult second = service.analyze(documents);

        assertEquals(first, second);
        assertSame(first, second);
        assertEquals(8991, second.totals().strictRefundAmount());
    }

    private DocumentBundleAnalysisService makeService(Map<String, ExtractionResult> extractionByPath) {
        TextExtractionService textExtractionService = uploadedFile -> {
            ExtractionResult result = extractionByPath.get(uploadedFile.getStoragePath());
            assertNotNull(result, "Missing extraction fixture for " + uploadedFile.getStoragePath());
            return result;
        };

        ContractFieldExtractor contractFieldExtractor = new ContractFieldExtractorImpl();
        DocumentTypeClassifier documentTypeClassifier = new DocumentTypeClassifierImpl(new ObjectMapper());
        BundleDocumentClassifier bundleDocumentClassifier = new BundleDocumentClassifier(documentTypeClassifier);
        LayoutAndBlockExtractor layoutAndBlockExtractor = new LayoutAndBlockExtractor();
        MonetaryEntityExtractor monetaryEntityExtractor = new MonetaryEntityExtractor();
        AmountClassifier amountClassifier = new AmountClassifier();
        BundleLinkingService bundleLinkingService = new BundleLinkingService();
        RefundRulesEngine refundRulesEngine = new RefundRulesEngine();
        BundleAnalysisCacheService bundleAnalysisCacheService = new BundleAnalysisCacheService();

        return new DocumentBundleAnalysisServiceImpl(
                textExtractionService,
                contractFieldExtractor,
                bundleDocumentClassifier,
                layoutAndBlockExtractor,
                monetaryEntityExtractor,
                amountClassifier,
                bundleLinkingService,
                refundRulesEngine,
                bundleAnalysisCacheService,
                new ObjectMapper()
        );
    }

    private BundleDocumentInput document(String storagePath, String originalName, String roleKey, String mimeType) {
        return new BundleDocumentInput(storagePath, originalName, mimeType, roleKey, null);
    }

    private ExtractionResult extraction(String text) {
        return extraction(text, AnalysisSource.PDF_TEXT, 0.95d);
    }

    private ExtractionResult extraction(String text, AnalysisSource source, double confidence) {
        return new ExtractionResult(
                text,
                text,
                1,
                BigDecimal.valueOf(confidence).setScale(4, RoundingMode.HALF_UP),
                source
        );
    }
}
