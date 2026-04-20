package com.helpzaim.refund.bundleanalysis.service;

import com.helpzaim.refund.bundleanalysis.model.BundleAmountType;
import com.helpzaim.refund.bundleanalysis.model.BundleDocumentType;
import org.springframework.stereotype.Service;

import java.math.BigDecimal;
import java.math.RoundingMode;
import java.util.ArrayList;
import java.util.List;
import java.util.Locale;

@Service
public class AmountClassifier {

    private static final List<String> STOP_MARKERS = List.of(
            "сумма займа",
            "сумма кредита",
            "сумма предоставляемого займа",
            "кредитный лимит",
            "лимит кредитования",
            "полная стоимость потребительского займа",
            "полная стоимость кредита",
            "полная стоимость займа",
            "размер полной стоимости кредита",
            "общая сумма платежей заемщика",
            "график платежей",
            "основной долг",
            "проценты",
            "процентов годовых",
            "процентная ставка",
            "сумма платежа",
            "размер платежа",
            "ежемесячный платеж",
            "возврат займа",
            "задолженность",
            "неустойка",
            "штраф",
            "пени",
            "страховая сумма",
            "страховая выплата",
            "размер страховых выплат",
            "срок действия лицензии",
            "территория действия",
            "количество токенов",
            "токенов",
            "токен",
            "срок страхования",
            "лимит"
    );

    private static final List<String> POSITIVE_MARKERS = List.of(
            "стоимость услуги",
            "стоимость страхования",
            "стоимость страховой услуги",
            "стоимость лицензии",
            "стоимость лицензионного ключа",
            "стоимость пакета",
            "стоимость программы",
            "стоимость предоставления права использования",
            "сумма платы",
            "плата за участие",
            "договор страхования",
            "коллективное страхование",
            "телемедицина",
            "медицинская услуга",
            "юридическая услуга",
            "дополнительная услуга",
            "дополнительные услуги",
            "доступ к приложению",
            "консультация юриста",
            "психолог",
            "доктор",
            "онлайн-доктор",
            "электронный доктор",
            "будь в курсе",
            "забота от соседа",
            "виртуальная клиника",
            "cashmed",
            "call4life",
            "amulex",
            "laplass",
            "национальная юридическая служба",
            "сириус",
            "velstar",
            "клик it",
            "витамед",
            "цифромарс",
            "еюс",
            "eqscoreplus",
            "unisafe",
            "chargeback"
    );

    private static final List<String> NON_REFUNDABLE_NUMERIC_MARKERS = List.of(
            "страховая сумма",
            "страховая выплата",
            "сумма страховой выплаты",
            "размер страховых выплат",
            "страховой случай",
            "страховые риски",
            "срок страхования",
            "срок действия лицензии",
            "территория действия",
            "срок действия",
            "количество токенов",
            "токенов",
            "токен",
            "лимит",
            "консультац",
            "временная утрата",
            "инвалидности",
            "не подключались",
            "не подключалась",
            "не подключен",
            "не применимо",
            "услуги отсутствуют",
            "доход",
            "зарплат",
            "размер полной стоимости кредита",
            "полная стоимость кредита",
            "полная стоимость займа",
            "полная стоимость потребительского займа",
            "примерный размер среднемесячного платежа",
            "сумма кредита",
            "размер полной стоимости кредита",
            "полная стоимость потребительского кредита",
            "размер страховых выплат",
            "страховая выплата",
            "лимит кредитования",
            "кредитный лимит"
    );

    public Classification classify(BundleDocumentType documentType, MonetaryEntityExtractor.ExtractedAmount extractedAmount, String extractionMethod) {
        String context = normalize(extractedAmount.contextText());
        Integer value = extractedAmount.normalizedValue();
        BigDecimal confidence = BigDecimal.valueOf(0.42d).setScale(4, RoundingMode.HALF_UP);

        BundleAmountType hardNegativeType = classifyByStopRules(context);
        if (hardNegativeType != null) {
            return excluded(
                    hardNegativeType,
                    confidence.add(BigDecimal.valueOf(0.18d)),
                    hardNegativeType.wireValue(),
                    matchedMarkers(context, STOP_MARKERS)
            );
        }

        if (containsAny(context, NON_REFUNDABLE_NUMERIC_MARKERS)) {
            return excluded(
                    deriveNonRefundableType(context),
                    BigDecimal.valueOf(0.26d),
                    "non_refundable_metric_context",
                    matchedMarkers(context, NON_REFUNDABLE_NUMERIC_MARKERS)
            );
        }

        boolean hasPositiveMarker = containsAny(context, POSITIVE_MARKERS);
        boolean positiveDocType = documentType.trustedServiceDocument() && !documentType.loanLike();
        boolean strongServiceEvidence = hasStrongFieldSignal(context)
                || containsAny(context, List.of(
                "cashmed",
                "call4life",
                "витамед",
                "velstar",
                "клик it",
                "электронный доктор",
                "онлайн-доктор",
                "будь в курсе",
                "виртуальная клиника",
                "amulex",
                "laplass",
                "согласно тарифу",
                "согласно тарифному плану",
                "лицензионного ключа"
        ));

        if (documentType.loanLike() && !strongServiceEvidence) {
            return excluded(
                    BundleAmountType.UNKNOWN_NON_REFUNDABLE_AMOUNT,
                    BigDecimal.valueOf(0.22d),
                    "loan_contract_without_service_evidence",
                    matchedMarkers(context, STOP_MARKERS)
            );
        }

        if (!(hasPositiveMarker || positiveDocType || strongServiceEvidence)) {
            return excluded(
                    BundleAmountType.UNKNOWN_NON_REFUNDABLE_AMOUNT,
                    confidence,
                    "no_refund_context",
                    List.of()
            );
        }

        if (value == null || value < 50) {
            return excluded(
                    deriveNonRefundableType(context),
                    BigDecimal.valueOf(0.24d),
                    "amount_too_small",
                    List.of()
            );
        }

        if (value > 500_000) {
            return excluded(
                    BundleAmountType.UNKNOWN_NON_REFUNDABLE_AMOUNT,
                    BigDecimal.valueOf(0.24d),
                    "amount_too_large",
                    List.of()
            );
        }

        if ("ocr".equals(extractionMethod)) {
            if (!context.contains("стоимость") && !context.contains("согласно тариф")) {
                confidence = confidence.subtract(BigDecimal.valueOf(0.10d));
            }
            if (String.valueOf(value).length() <= 3) {
                return excluded(
                        deriveNonRefundableType(context),
                        confidence.subtract(BigDecimal.valueOf(0.10d)),
                        "ocr_value_is_too_short",
                        List.of()
                );
            }
        }

        BundleAmountType type = classifyRefundableType(context, documentType);
        confidence = confidence
                .add(hasPositiveMarker ? BigDecimal.valueOf(0.22d) : BigDecimal.valueOf(0.12d))
                .add(positiveDocType ? BigDecimal.valueOf(0.16d) : BigDecimal.ZERO)
                .add(hasStrongFieldSignal(context) ? BigDecimal.valueOf(0.10d) : BigDecimal.ZERO)
                .setScale(4, RoundingMode.HALF_UP);

        return included(
                type,
                normalize(confidence),
                resolveIncludeReason(type, context, documentType),
                matchedMarkers(context, POSITIVE_MARKERS)
        );
    }

    private BundleAmountType classifyByStopRules(String context) {
        if (context.contains("кредитный лимит") || context.contains("лимит кредитования")) {
            return BundleAmountType.CREDIT_LIMIT;
        }
        if (context.contains("сумма займа") || context.contains("сумма кредита") || context.contains("сумма предоставляемого займа")) {
            return BundleAmountType.LOAN_AMOUNT;
        }
        if (context.contains("полная стоимость")) {
            return BundleAmountType.PSK_CASH_AMOUNT;
        }
        if (context.contains("общая сумма платежей заемщика") || context.contains("сумма к возврату")) {
            return BundleAmountType.PAYMENT_SCHEDULE_TOTAL;
        }
        if (context.contains("ежемесячный платеж") || context.contains("размер платежа") || context.contains("сумма платежа")) {
            return BundleAmountType.PAYMENT_AMOUNT;
        }
        if (context.contains("основной долг")) {
            return BundleAmountType.PRINCIPAL_COMPONENT;
        }
        if (context.contains("процентная ставка") || context.contains("процентов годовых") || context.contains("%")) {
            return BundleAmountType.INTEREST_RATE_PERCENT;
        }
        if (context.contains("проценты")) {
            return BundleAmountType.INTEREST_COMPONENT;
        }
        if (context.contains("страховая сумма") || context.contains("страховая выплата") || context.contains("размер страховых выплат")) {
            return BundleAmountType.INSURANCE_SUM;
        }
        if (context.contains("страховая премия")) {
            return BundleAmountType.INSURANCE_PREMIUM;
        }
        if (context.contains("количество токенов") || context.contains("токенов") || context.contains("токен")) {
            return BundleAmountType.TOKEN_COUNT;
        }
        if (context.contains("срок действия лицензии") || context.contains("срок страхования")
                || context.contains(" дней") || context.contains(" день") || context.contains(" дня")) {
            return BundleAmountType.REFUND_WINDOW_DAYS;
        }
        if (context.contains("штраф") || context.contains("неустойк") || context.contains("пени")) {
            return BundleAmountType.PENALTY;
        }
        return null;
    }

    private BundleAmountType classifyRefundableType(String context, BundleDocumentType documentType) {
        if (context.contains("стоимость лицензионного ключа")
                || context.contains("стоимость лицензии")
                || documentType == BundleDocumentType.SOFTWARE_LICENSE) {
            return BundleAmountType.LICENSE_PRICE;
        }
        if (context.contains("согласно тарифу") || context.contains("согласно тарифному плану")) {
            return BundleAmountType.TARIFF_PRICE;
        }
        if (context.contains("стоимость услуги")
                || context.contains("стоимость страхования")
                || context.contains("стоимость страховой услуги")
                || context.contains("стоимость предоставления права использования")
                || documentType == BundleDocumentType.ADDITIONAL_SERVICES_STATEMENT
                || documentType == BundleDocumentType.MEDICAL_SERVICE_APPLICATION
                || documentType == BundleDocumentType.LEGAL_SERVICE_APPLICATION
                || documentType == BundleDocumentType.SERVICE_CERTIFICATE
                || documentType == BundleDocumentType.INSURANCE_APPLICATION
                || documentType == BundleDocumentType.INSURANCE_KID
                || documentType == BundleDocumentType.INSURANCE_POLICY) {
            return BundleAmountType.SERVICE_PRICE;
        }
        return BundleAmountType.UNKNOWN_REFUNDABLE_FEE;
    }

    private BundleAmountType deriveNonRefundableType(String context) {
        if (context.contains("страховая сумма") || context.contains("страховая выплата")) {
            return BundleAmountType.INSURANCE_SUM;
        }
        if (context.contains("токен")) {
            return BundleAmountType.TOKEN_COUNT;
        }
        if (context.contains("дней") || context.contains("дня") || context.contains("день")) {
            return BundleAmountType.REFUND_WINDOW_DAYS;
        }
        if (context.contains("процент")) {
            return BundleAmountType.INTEREST_RATE_PERCENT;
        }
        return BundleAmountType.UNKNOWN_NON_REFUNDABLE_AMOUNT;
    }

    private boolean hasStrongFieldSignal(String context) {
        return context.contains("стоимость")
                || context.contains("лицензионного ключа")
                || context.contains("стоимость программы")
                || context.contains("стоимость пакета")
                || context.contains("стоимость страховой услуги")
                || context.contains("стоимость страхования")
                || context.contains("стоимость предоставления права использования")
                || context.contains("сумма платы")
                || context.contains("согласно тарифу")
                || context.contains("согласно тарифному плану");
    }

    private String resolveIncludeReason(BundleAmountType type, String context, BundleDocumentType documentType) {
        if (documentType.primaryPriceSource()) {
            return "primary_price_source:addition_services_statement";
        }
        if (type == BundleAmountType.LICENSE_PRICE) {
            return "structured_license_price_line";
        }
        if (type == BundleAmountType.TARIFF_PRICE) {
            return "structured_tariff_price_line";
        }
        if (documentType == BundleDocumentType.INSURANCE_KID || documentType == BundleDocumentType.INSURANCE_POLICY) {
            return "structured_insurance_price_line";
        }
        if (context.contains("стоимость услуги")) {
            return "structured_service_price_line";
        }
        return "trusted_service_context";
    }

    private Classification excluded(BundleAmountType type, BigDecimal confidence, String exclusionReason, List<String> markers) {
        return new Classification(type, normalize(confidence), false, exclusionReason, null, markers);
    }

    private Classification included(BundleAmountType type, BigDecimal confidence, String includeReason, List<String> markers) {
        return new Classification(type, normalize(confidence), true, null, includeReason, markers);
    }

    private boolean containsAny(String context, List<String> markers) {
        return markers.stream().anyMatch(context::contains);
    }

    private List<String> matchedMarkers(String context, List<String> markers) {
        List<String> matched = new ArrayList<>();
        for (String marker : markers) {
            if (context.contains(marker)) {
                matched.add(marker);
            }
        }
        return List.copyOf(matched);
    }

    private String normalize(String value) {
        if (value == null || value.isBlank()) {
            return "";
        }
        return value.replace('Ё', 'Е')
                .replace('ё', 'е')
                .toLowerCase(Locale.ROOT)
                .replaceAll("\\s+", " ")
                .trim();
    }

    private BigDecimal normalize(BigDecimal value) {
        if (value.compareTo(BigDecimal.ZERO) < 0) {
            return BigDecimal.ZERO.setScale(4, RoundingMode.HALF_UP);
        }
        if (value.compareTo(BigDecimal.valueOf(0.99d)) > 0) {
            return BigDecimal.valueOf(0.99d).setScale(4, RoundingMode.HALF_UP);
        }
        return value.setScale(4, RoundingMode.HALF_UP);
    }

    public record Classification(
            BundleAmountType amountType,
            BigDecimal confidence,
            boolean refundableCandidate,
            String exclusionReason,
            String includeReason,
            List<String> matchedMarkers
    ) {
    }
}
