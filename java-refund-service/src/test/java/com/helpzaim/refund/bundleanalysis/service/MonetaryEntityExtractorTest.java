package com.helpzaim.refund.bundleanalysis.service;

import org.junit.jupiter.api.Test;

import static org.junit.jupiter.api.Assertions.assertEquals;
import static org.junit.jupiter.api.Assertions.assertFalse;
import static org.junit.jupiter.api.Assertions.assertTrue;

class MonetaryEntityExtractorTest {

    @Test
    void test_it_extracts_amount_from_previous_label_line_and_skips_numeric_identifiers() {
        LayoutAndBlockExtractor layoutExtractor = new LayoutAndBlockExtractor();
        MonetaryEntityExtractor extractor = new MonetaryEntityExtractor();

        LayoutAndBlockExtractor.ExtractedLayout layout = layoutExtractor.extractStructured("""
                Лицензия Velstar VIP
                Стоимость лицензии
                8991 руб.
                Номер лицензии: 7125000135
                Телефон: 79829161077
                """);

        MonetaryEntityExtractor.ExtractionBatchResult result = extractor.extract("license-scan.png", layout);

        assertEquals(1, result.amounts().size());
        assertEquals(8991, result.amounts().get(0).normalizedValue());
        assertTrue(result.amounts().get(0).contextText().contains("Стоимость лицензии"));
        assertTrue(result.warnings().stream().anyMatch(item -> item.contains("цифровых идентификаторов")));
    }

    @Test
    void test_it_keeps_stop_rule_amounts_available_for_further_classification() {
        LayoutAndBlockExtractor layoutExtractor = new LayoutAndBlockExtractor();
        MonetaryEntityExtractor extractor = new MonetaryEntityExtractor();

        LayoutAndBlockExtractor.ExtractedLayout layout = layoutExtractor.extractStructured("""
                Договор займа № 12345
                Общая сумма платежей заемщика: 29058.63 руб.
                """);

        MonetaryEntityExtractor.ExtractionBatchResult result = extractor.extract("loan-contract.pdf", layout);

        assertEquals(1, result.amounts().size());
        assertEquals(29058, result.amounts().get(0).normalizedValue());
        assertFalse(result.amounts().get(0).contextText().isBlank());
    }

    @Test
    void test_it_extracts_program_price_and_skips_tokens_and_insurance_sum() {
        LayoutAndBlockExtractor layoutExtractor = new LayoutAndBlockExtractor();
        MonetaryEntityExtractor extractor = new MonetaryEntityExtractor();

        LayoutAndBlockExtractor.ExtractedLayout layout = layoutExtractor.extractStructured("""
                Приложение № 1
                Стоимость предоставления права использования Программы
                ПЭВМ «Программно-аппаратный комплекс «Электронный доктор»
                1390.00
                Количество токенов: 13600 шт.
                Страховая сумма: 80000 руб.
                """);

        MonetaryEntityExtractor.ExtractionBatchResult result = extractor.extract("online-doctor.pdf", layout);

        assertEquals(1, result.amounts().size());
        assertEquals(1390, result.amounts().get(0).normalizedValue());
        assertTrue(result.amounts().get(0).contextText().contains("Стоимость предоставления права использования"));
    }

    @Test
    void test_it_keeps_full_package_prices_for_kit_documents() {
        LayoutAndBlockExtractor layoutExtractor = new LayoutAndBlockExtractor();
        MonetaryEntityExtractor extractor = new MonetaryEntityExtractor();

        LayoutAndBlockExtractor.ExtractedLayout layout = layoutExtractor.extractStructured("""
                АО «КИТ»
                Пакет: Velstar VIP
                Стоимость: 8991 руб.
                clickservice.com/cabinet
                Пакет: Стандарт
                Стоимость: 5994 руб.
                Сумма займа: 3000 руб.
                """);

        MonetaryEntityExtractor.ExtractionBatchResult result = extractor.extract("kit-license.png", layout);

        assertTrue(result.amounts().stream().anyMatch(item -> item.normalizedValue() != null && item.normalizedValue() == 8991));
        assertTrue(result.amounts().stream().anyMatch(item -> item.normalizedValue() != null && item.normalizedValue() == 5994));
        assertFalse(result.amounts().stream().anyMatch(item -> item.normalizedValue() != null && item.normalizedValue() == 991));
        assertFalse(result.amounts().stream().anyMatch(item -> item.normalizedValue() != null && item.normalizedValue() == 594));
    }
}
