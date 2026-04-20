package com.helpzaim.refund.bundleanalysis.service;

import org.junit.jupiter.api.Test;

import java.math.BigDecimal;

import static org.junit.jupiter.api.Assertions.assertEquals;
import static org.junit.jupiter.api.Assertions.assertFalse;
import static org.junit.jupiter.api.Assertions.assertNull;
import static org.junit.jupiter.api.Assertions.assertTrue;

class SafeNumericFieldParserTest {

    @Test
    void test_passport_numeric_string_is_not_parsed_as_integer_money() {
        SafeNumericFieldParser.ParseOutcome outcome = SafeNumericFieldParser.parseMoney(
                "Паспорт: 7125000135",
                "7125000135",
                "Паспорт: 7125000135",
                "passport-scan.png",
                1,
                "passport_number",
                "test"
        );

        assertEquals(SafeNumericFieldParser.ParsedFieldType.PASSPORT, outcome.fieldType());
        assertFalse(outcome.monetary());
        assertNull(outcome.normalizedRubles());
    }

    @Test
    void test_phone_numeric_string_is_not_parsed_as_integer_money() {
        SafeNumericFieldParser.ParseOutcome outcome = SafeNumericFieldParser.parseMoney(
                "Телефон: 79829161077",
                "79829161077",
                "Телефон: 79829161077",
                "phone-scan.png",
                1,
                "phone",
                "test"
        );

        assertEquals(SafeNumericFieldParser.ParsedFieldType.PHONE, outcome.fieldType());
        assertFalse(outcome.monetary());
        assertNull(outcome.normalizedRubles());
    }

    @Test
    void test_numeric_contract_identifier_is_not_parsed_as_integer_money() {
        SafeNumericFieldParser.ParseOutcome outcome = SafeNumericFieldParser.parseMoney(
                "Договор № 3870548612",
                "3870548612",
                "Договор № 3870548612",
                "contract.pdf",
                1,
                "contract_number",
                "test"
        );

        assertEquals(SafeNumericFieldParser.ParsedFieldType.IDENTIFIER, outcome.fieldType());
        assertFalse(outcome.monetary());
        assertNull(outcome.normalizedRubles());
    }

    @Test
    void test_money_field_is_parsed_as_big_decimal() {
        SafeNumericFieldParser.ParseOutcome outcome = SafeNumericFieldParser.parseMoney(
                "Общая сумма платежей заемщика: 29058.63 руб.",
                "29058.63",
                "Общая сумма платежей заемщика: 29058.63 руб.",
                "loan.pdf",
                1,
                "full_repayment_amount",
                "test"
        );

        assertEquals(SafeNumericFieldParser.ParsedFieldType.MONEY, outcome.fieldType());
        assertTrue(outcome.monetary());
        assertEquals(new BigDecimal("29058.63"), outcome.monetaryValue());
        assertEquals(29058, outcome.normalizedRubles());
    }

    @Test
    void test_cost_field_with_spacing_keeps_leading_digit() {
        SafeNumericFieldParser.ParseOutcome outcome = SafeNumericFieldParser.parseMoney(
                "Стоимость: 8 991 руб.",
                "8 991",
                "Пакет: Velstar VIP. Стоимость: 8 991 руб.",
                "kit-license.pdf",
                1,
                "service_price",
                "test"
        );

        assertEquals(SafeNumericFieldParser.ParsedFieldType.MONEY, outcome.fieldType());
        assertTrue(outcome.monetary());
        assertEquals(8991, outcome.normalizedRubles());
    }

    @Test
    void test_token_count_and_insurance_sum_are_not_parsed_as_money() {
        SafeNumericFieldParser.ParseOutcome tokens = SafeNumericFieldParser.parseMoney(
                "Количество токенов: 13600 шт.",
                "13600",
                "Количество токенов: 13600 шт.",
                "service-certificate.pdf",
                1,
                "token_count",
                "test"
        );
        SafeNumericFieldParser.ParseOutcome insuranceSum = SafeNumericFieldParser.parseMoney(
                "Страховая сумма: 80000 руб.",
                "80000",
                "Страховая сумма: 80000 руб.",
                "insurance-certificate.pdf",
                1,
                "insurance_sum",
                "test"
        );

        assertEquals(SafeNumericFieldParser.ParsedFieldType.TEXT, tokens.fieldType());
        assertFalse(tokens.monetary());
        assertNull(tokens.normalizedRubles());

        assertEquals(SafeNumericFieldParser.ParsedFieldType.TEXT, insuranceSum.fieldType());
        assertFalse(insuranceSum.monetary());
        assertNull(insuranceSum.normalizedRubles());
    }
}
