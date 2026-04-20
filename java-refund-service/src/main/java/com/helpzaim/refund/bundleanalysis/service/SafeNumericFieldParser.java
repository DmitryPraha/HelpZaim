package com.helpzaim.refund.bundleanalysis.service;

import org.slf4j.Logger;
import org.slf4j.LoggerFactory;

import java.math.BigDecimal;
import java.math.RoundingMode;
import java.util.List;
import java.util.Locale;
import java.util.Objects;
import java.util.regex.Pattern;

public final class SafeNumericFieldParser {

    private static final Logger log = LoggerFactory.getLogger(SafeNumericFieldParser.class);

    private static final Pattern DIGITS_ONLY_PATTERN = Pattern.compile("\\d+");
    private static final Pattern DATE_PATTERN = Pattern.compile(".*\\d{2}[./-]\\d{2}[./-]\\d{2,4}.*");

    private static final List<String> MONEY_MARKERS = List.of(
            "руб",
            "₽",
            "rur",
            "стоимость",
            "сумма",
            "оплата",
            "платеж",
            "в размере",
            "к возврату",
            "итого",
            "взнос"
    );

    private static final List<String> IDENTIFIER_MARKERS = List.of(
            "номер договора",
            "договор №",
            "договор n",
            "policy",
            "полис",
            "идентификатор",
            "account",
            "счет",
            "р/с",
            "лицевой счет",
            "инн",
            "кпп",
            "огрн",
            "бик",
            "лиценз",
            "номер",
            "№"
    );

    private static final List<String> PHONE_MARKERS = List.of(
            "телефон",
            "контакт",
            "мобиль",
            "phone"
    );

    private static final List<String> PASSPORT_MARKERS = List.of(
            "паспорт",
            "серия",
            "номер паспорта",
            "удостоверяющ",
            "passport"
    );

    private static final List<String> NON_MONEY_NUMERIC_MARKERS = List.of(
            "срок страхования",
            "срок действия",
            "срок действия сертификата",
            "срок действия лицензии",
            "календарных дней",
            "количество токенов",
            "токенов",
            "токены",
            "токен",
            "консультац",
            "страховая сумма",
            "страховая выплата",
            "сумма страховой выплаты",
            "сумма покрытия",
            "страховой случай",
            "страховые риски",
            "лимит",
            "риски",
            "временная утрата",
            "инвалидности",
            "погребение",
            "страховщик"
    );

    private SafeNumericFieldParser() {
    }

    public static ParseOutcome parseMoney(
            String rawText,
            String rawValue,
            String contextText,
            String sourceFileName,
            Integer sourcePage,
            String fieldName,
            String stage
    ) {
        ParsedFieldType fieldType = inferFieldType(rawText, rawValue, contextText);
        String trimmedRawValue = rawValue == null ? "" : rawValue.trim();

        if (fieldType != ParsedFieldType.MONEY) {
            String warning = shouldWarnAboutSkippedNumeric(trimmedRawValue, fieldType)
                    ? "Часть длинных цифровых идентификаторов исключена из денежного анализа."
                    : null;
            return new ParseOutcome(fieldType, null, null, warning, false);
        }

        try {
            BigDecimal monetaryValue = normalizeMoney(rawValue);
            if (monetaryValue == null || monetaryValue.compareTo(BigDecimal.ZERO) <= 0) {
                return logAndSkip(
                        rawValue,
                        fieldType,
                        sourceFileName,
                        sourcePage,
                        fieldName,
                        stage,
                        "money_value_is_blank_or_non_positive",
                        "Часть OCR-значений не удалось надежно интерпретировать как сумму."
                );
            }

            BigDecimal normalizedRubles = monetaryValue.setScale(0, RoundingMode.DOWN);
            if (normalizedRubles.compareTo(BigDecimal.valueOf(Integer.MAX_VALUE)) > 0) {
                return logAndSkip(
                        rawValue,
                        fieldType,
                        sourceFileName,
                        sourcePage,
                        fieldName,
                        stage,
                        "money_value_exceeds_integer_range",
                        "Часть OCR-значений не удалось надежно интерпретировать как сумму."
                );
            }

            return new ParseOutcome(
                    fieldType,
                    monetaryValue,
                    normalizedRubles.intValueExact(),
                    null,
                    true
            );
        } catch (RuntimeException exception) {
            log.warn(
                    "Non-fatal numeric parsing issue in refund analysis: stage={}, field={}, file={}, page={}, raw={}, inferredType={}, error={}",
                    stage,
                    fieldName,
                    Objects.requireNonNullElse(sourceFileName, "<unknown>"),
                    sourcePage == null ? "?" : sourcePage,
                    abbreviate(rawValue),
                    fieldType.wireValue(),
                    exception.getMessage()
            );

            return new ParseOutcome(
                    fieldType,
                    null,
                    null,
                    "Часть OCR-значений не удалось надежно интерпретировать как сумму.",
                    false
            );
        }
    }

    static ParsedFieldType inferFieldType(String rawText, String rawValue, String contextText) {
        String localContext = normalize(rawText);
        String mergedContext = localContext + " " + normalize(contextText);
        String digitsOnly = digitsOnly(rawValue);
        boolean localMoneySignal = hasAny(localContext, MONEY_MARKERS);
        boolean explicitMoneySignal = localMoneySignal || hasAny(mergedContext, MONEY_MARKERS);

        if (DATE_PATTERN.matcher(Objects.requireNonNullElse(rawText, "")).matches()) {
            return ParsedFieldType.DATE;
        }

        if (looksLikePhone(localContext, digitsOnly) || looksLikePhone(mergedContext, digitsOnly)) {
            return ParsedFieldType.PHONE;
        }

        if (looksLikePassport(localContext, digitsOnly) || looksLikePassport(mergedContext, digitsOnly)) {
            return ParsedFieldType.PASSPORT;
        }

        if (looksLikeNonMoneyMetric(localContext, explicitMoneySignal)
                || looksLikeNonMoneyMetric(mergedContext, explicitMoneySignal)) {
            return ParsedFieldType.TEXT;
        }

        if (looksLikeIdentifier(localContext, digitsOnly, localMoneySignal)
                || looksLikeIdentifier(mergedContext, digitsOnly, explicitMoneySignal)) {
            return ParsedFieldType.IDENTIFIER;
        }

        if (explicitMoneySignal) {
            return ParsedFieldType.MONEY;
        }

        if (!digitsOnly.isBlank() && digitsOnly.length() <= 8) {
            return ParsedFieldType.MONEY;
        }

        return ParsedFieldType.TEXT;
    }

    private static ParseOutcome logAndSkip(
            String rawValue,
            ParsedFieldType fieldType,
            String sourceFileName,
            Integer sourcePage,
            String fieldName,
            String stage,
            String reason,
            String userWarning
    ) {
        log.warn(
                "Skipping non-fatal numeric parse candidate in refund analysis: stage={}, field={}, file={}, page={}, raw={}, inferredType={}, reason={}",
                stage,
                fieldName,
                Objects.requireNonNullElse(sourceFileName, "<unknown>"),
                sourcePage == null ? "?" : sourcePage,
                abbreviate(rawValue),
                fieldType.wireValue(),
                reason
        );

        return new ParseOutcome(fieldType, null, null, userWarning, false);
    }

    private static BigDecimal normalizeMoney(String rawValue) {
        if (rawValue == null || rawValue.isBlank()) {
            return null;
        }

        String compact = rawValue
                .replace(" ", "")
                .replace("\u00A0", "")
                .replace("\u202F", "");

        if (compact.isBlank()) {
            return null;
        }

        String normalized;
        int separatorIndex = Math.max(compact.lastIndexOf(','), compact.lastIndexOf('.'));
        if (separatorIndex > 0) {
            int decimals = compact.length() - separatorIndex - 1;
            if (decimals >= 1 && decimals <= 2) {
                String integerPart = compact.substring(0, separatorIndex).replace(",", "").replace(".", "");
                String decimalPart = compact.substring(separatorIndex + 1).replace(",", "").replace(".", "");
                normalized = integerPart + "." + decimalPart;
            } else {
                normalized = compact.replace(",", "").replace(".", "");
            }
        } else {
            normalized = compact;
        }

        if (!normalized.matches("\\d+(?:\\.\\d{1,2})?")) {
            return null;
        }

        return new BigDecimal(normalized).setScale(2, RoundingMode.HALF_UP);
    }

    private static boolean looksLikePhone(String context, String digitsOnly) {
        return digitsOnly.length() == 11
                && (digitsOnly.startsWith("79") || digitsOnly.startsWith("89") || hasAny(context, PHONE_MARKERS));
    }

    private static boolean looksLikePassport(String context, String digitsOnly) {
        return digitsOnly.length() == 10 && hasAny(context, PASSPORT_MARKERS);
    }

    private static boolean looksLikeIdentifier(String context, String digitsOnly, boolean explicitMoneySignal) {
        if (digitsOnly.isBlank()) {
            return false;
        }

        if (hasAny(context, IDENTIFIER_MARKERS) && !explicitMoneySignal) {
            return true;
        }

        return digitsOnly.length() >= 9 && !explicitMoneySignal;
    }

    private static boolean looksLikeNonMoneyMetric(String context, boolean explicitMoneySignal) {
        if (context.isBlank()) {
            return false;
        }

        if (hasAny(context, NON_MONEY_NUMERIC_MARKERS)) {
            return true;
        }

        return explicitMoneySignal
                && (context.contains("страховая сумма")
                || context.contains("срок страхования")
                || context.contains("срок действия"));
    }

    private static boolean shouldWarnAboutSkippedNumeric(String rawValue, ParsedFieldType fieldType) {
        String digits = digitsOnly(rawValue);
        return !digits.isBlank()
                && digits.length() >= 9
                && (fieldType == ParsedFieldType.IDENTIFIER
                || fieldType == ParsedFieldType.PASSPORT
                || fieldType == ParsedFieldType.PHONE);
    }

    private static boolean hasAny(String text, List<String> markers) {
        return markers.stream().anyMatch(text::contains);
    }

    private static String normalize(String value) {
        if (value == null || value.isBlank()) {
            return "";
        }

        return value
                .replace('Ё', 'Е')
                .replace('ё', 'е')
                .toLowerCase(Locale.ROOT);
    }

    private static String digitsOnly(String value) {
        if (value == null || value.isBlank()) {
            return "";
        }

        return value.replaceAll("\\D+", "");
    }

    private static String abbreviate(String value) {
        if (value == null) {
            return "";
        }

        return value.length() <= 80 ? value : value.substring(0, 80);
    }

    public enum ParsedFieldType {
        MONEY("money"),
        PERCENT("percent"),
        IDENTIFIER("identifier"),
        PHONE("phone"),
        PASSPORT("passport"),
        DATE("date"),
        TEXT("text");

        private final String wireValue;

        ParsedFieldType(String wireValue) {
            this.wireValue = wireValue;
        }

        public String wireValue() {
            return wireValue;
        }
    }

    public record ParseOutcome(
            ParsedFieldType fieldType,
            BigDecimal monetaryValue,
            Integer normalizedRubles,
            String warning,
            boolean monetary
    ) {
    }
}
