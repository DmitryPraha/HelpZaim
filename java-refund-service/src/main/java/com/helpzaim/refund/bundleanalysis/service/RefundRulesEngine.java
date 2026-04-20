package com.helpzaim.refund.bundleanalysis.service;

import com.helpzaim.refund.bundleanalysis.model.BundleAmountCandidate;
import com.helpzaim.refund.bundleanalysis.model.BundleAmountType;
import com.helpzaim.refund.bundleanalysis.model.BundleConfidenceLevel;
import com.helpzaim.refund.bundleanalysis.model.BundleDocumentType;
import com.helpzaim.refund.bundleanalysis.model.BundleServiceFound;
import com.helpzaim.refund.bundleanalysis.model.BundleTotals;
import org.springframework.stereotype.Service;

import java.math.BigDecimal;
import java.math.RoundingMode;
import java.util.ArrayList;
import java.util.Comparator;
import java.util.LinkedHashMap;
import java.util.LinkedHashSet;
import java.util.List;
import java.util.Locale;
import java.util.Map;
import java.util.regex.Pattern;
import java.util.regex.Matcher;

@Service
public class RefundRulesEngine {

    private static final Pattern CLAIM_AMOUNT_PATTERN = Pattern.compile(
            "(?iu)(?:прошу|требую)\\s+вернуть[^\\d]{0,120}(\\d[\\d\\s]*(?:[.,]\\d{1,2})?)\\s*(?:руб(?:лей|ля|\\.)?|₽)"
    );
    private static final Pattern PREFERRED_TOTAL_PATTERN = Pattern.compile(
            "(?iu)(?:общ(?:ая|ую)\\s+стоимость\\s+услуг|общ(?:ая|ую)\\s+сумм(?:а|у)\\s+списан(?:ных|ных\\s+денежных\\s+средств)|итого\\s+к\\s+возврату)[^\\d]{0,80}(\\d[\\d\\s]*(?:[.,]\\d{1,2})?)"
    );
    private static final Pattern QUOTED_PROGRAM_PATTERN = Pattern.compile(
            "(?iu)(?:по\\s+программе|тариф(?:у|ному\\s+плану))\\s+[«\"]([^»\"]+)[»\"]"
    );
    private static final Pattern PACKAGE_PATTERN = Pattern.compile(
            "(?iu)пакет\\s*:\\s*([^\\n\\r.]{2,80}?)(?=(?:\\.|\\s+стоимость|$))"
    );

    public RulesResult resolve(
            List<BundleAmountCandidate> amountCandidates,
            List<BundleLinkingService.LinkedDocument> linkedDocuments
    ) {
        Map<String, BundleServiceFound> deduplicated = new LinkedHashMap<>();
        Map<String, BundleLinkingService.LinkedDocument> linkedByFile = new LinkedHashMap<>();
        List<String> explanation = new ArrayList<>();
        List<String> warnings = new ArrayList<>();

        int claimStrictAmount = 0;
        int preferredTotal = 0;
        boolean hasExcludedLoanAmounts = false;
        boolean hasReliableLoanContract = false;
        boolean hasStrongNegativeEvidence = false;
        boolean hasWeaklyLinkedRefundableCandidates = false;
        boolean hasAdditionalServicesStatementCandidate = amountCandidates.stream().anyMatch(candidate ->
                candidate.refundableCandidate()
                        && candidate.normalizedValue() != null
                        && candidate.normalizedValue() > 0
                        && candidate.sourceDocumentType().primaryPriceSource()
        );

        for (BundleLinkingService.LinkedDocument linkedDocument : linkedDocuments) {
            BundleLinkingService.BundleDocumentSnapshot document = linkedDocument.document();
            linkedByFile.put(document.fileName(), linkedDocument);
            if ("not_applicable".equals(document.separateServicesClause())
                    || "no_related_contracts".equals(document.separateServicesClause())
                    || "free".equals(document.separateServicesClause())) {
                explanation.add("В основном договоре услуги за отдельную плату не указаны.");
                if (linkedDocument.linked() && document.documentType().loanLike()
                        && document.documentConfidence().compareTo(BigDecimal.valueOf(0.68d)) >= 0) {
                    hasStrongNegativeEvidence = true;
                }
            }
            if (linkedDocument.linked() && document.documentType().loanLike()
                    && document.documentConfidence().compareTo(BigDecimal.valueOf(0.68d)) >= 0) {
                hasReliableLoanContract = true;
            }
            if (!linkedDocument.linked() && !document.documentType().loanLike()) {
                warnings.add("Связь части документов с основным договором требует ручной проверки.");
            }
            if (document.ocrUsed() && document.extractionConfidence().compareTo(BigDecimal.valueOf(0.65d)) < 0) {
                warnings.add("Часть OCR-фрагментов имеет среднюю уверенность.");
            }

            claimStrictAmount = Math.max(claimStrictAmount, extractFirstAmount(CLAIM_AMOUNT_PATTERN, document.normalizedText()));
            if (isServiceDrivenDocument(document.documentType())) {
                preferredTotal = Math.max(preferredTotal, extractFirstAmount(PREFERRED_TOTAL_PATTERN, document.normalizedText()));
            }
        }

        for (BundleAmountCandidate candidate : amountCandidates) {
            if (!candidate.refundableCandidate()) {
                if (candidate.amountType().hardNegative()) {
                    hasExcludedLoanAmounts = true;
                }
                continue;
            }

            if (candidate.normalizedValue() == null || candidate.normalizedValue() <= 0) {
                continue;
            }

            if (hasAdditionalServicesStatementCandidate
                    && candidate.sourceDocumentType() != BundleDocumentType.ADDITIONAL_SERVICES_STATEMENT) {
                continue;
            }

            BundleLinkingService.LinkedDocument linkedDocument = linkedByFile.get(candidate.sourceFileName());
            boolean linked = linkedDocument == null || linkedDocument.linked();
            BigDecimal serviceConfidence = candidate.confidence();
            if (!linked) {
                serviceConfidence = serviceConfidence.min(BigDecimal.valueOf(0.58d).setScale(4, RoundingMode.HALF_UP));
                hasWeaklyLinkedRefundableCandidates = true;
            }

            String amountFocusedContext = amountFocusedContext(candidate);
            String resolvedName = serviceName(amountFocusedContext);
            BundleServiceFound newService = new BundleServiceFound(
                    mapServiceType(candidate.amountType(), amountFocusedContext, candidate.sourceDocumentType()),
                    resolvedName,
                    candidate.normalizedValue(),
                    candidate.sourceDocumentType(),
                    candidate.sourceFileName(),
                    candidate.pageNumber(),
                    amountFocusedContext,
                    serviceConfidence,
                    candidate.amountType(),
                    candidate.includeReason(),
                    sourcePriority(candidate.sourceDocumentType()),
                    semanticServiceKey(candidate, resolvedName, linkedDocument, amountFocusedContext)
            );
            String key = semanticServiceKey(candidate, resolvedName, linkedDocument, amountFocusedContext);

            BundleServiceFound existing = deduplicated.get(key);
            if (existing == null || shouldReplaceService(existing, newService)) {
                deduplicated.put(key, newService);
            }
        }

        List<BundleServiceFound> services = deduplicated.values().stream()
                .sorted(Comparator.comparingInt(BundleServiceFound::amount).reversed())
                .toList();
        boolean hasPrimaryPriceSourceServices = services.stream().anyMatch(service -> service.sourceDocumentType().primaryPriceSource());
        if (!hasPrimaryPriceSourceServices) {
            services = collapseGenericSemanticSiblings(services);
        }

        if (hasPrimaryPriceSourceServices) {
            services = services.stream()
                    .filter(service -> service.sourceDocumentType().primaryPriceSource())
                    .toList();
        }

        int strict = services.stream()
                .filter(service -> service.confidence().compareTo(BigDecimal.valueOf(0.72d)) >= 0)
                .mapToInt(BundleServiceFound::amount)
                .sum();
        int maxPossible = services.stream()
                .filter(service -> service.confidence().compareTo(BigDecimal.valueOf(0.50d)) >= 0)
                .mapToInt(BundleServiceFound::amount)
                .sum();

        if (claimStrictAmount > 0) {
            strict = Math.min(maxPossible > 0 ? maxPossible : claimStrictAmount, claimStrictAmount);
        } else if (strict == 0 && preferredTotal > 0) {
            strict = preferredTotal;
        }

        maxPossible = Math.max(maxPossible, strict);

        if (hasExcludedLoanAmounts) {
            explanation.add("Суммы из графика платежей, долга и полного возврата исключены из расчета.");
            warnings.add("Есть суммы в договоре займа, которые были исключены как невозвратные.");
        }
        if (hasAdditionalServicesStatementCandidate) {
            explanation.add("При наличии заявления о дополнительных услугах стоимость услуг берется из него, остальные документы используются как подтверждение.");
        }

        if (services.stream().anyMatch(service -> service.sourceDocumentType() == BundleDocumentType.SOFTWARE_LICENSE
                || service.sourceDocumentType() == BundleDocumentType.SERVICE_CERTIFICATE)) {
            explanation.add("Дополнительные услуги найдены в отдельных лицензиях или сертификатах.");
        }
        if (services.stream().anyMatch(service -> service.sourceDocumentType() == BundleDocumentType.RECEIPT
                || service.sourceDocumentType() == BundleDocumentType.PAYMENT_RECEIPT
                || service.sourceDocumentType() == BundleDocumentType.SCREEN_OR_ACCOUNT_SUMMARY)) {
            explanation.add("Есть отдельные подтверждения оплаты или движения денег.");
        }
        if (services.size() > 1) {
            explanation.add("Итоговая сумма собрана из нескольких документов.");
        }
        if (strict > 0 && maxPossible > strict) {
            warnings.add("Часть сумм не включена в strict result из-за недостаточной уверенности OCR или связи документов.");
        }
        if (hasWeaklyLinkedRefundableCandidates) {
            warnings.add("Часть возвратных сумм найдена в документах со спорной связью с текущим кейсом.");
        }
        if (services.isEmpty()) {
            if (hasStrongNegativeEvidence) {
                explanation.add("В загруженном договоре дополнительные услуги не подтверждены.");
            } else {
                warnings.add("Автоматически не удалось подтвердить возвратные услуги. Загрузите дополнительные документы или отправьте кейс на ручную проверку.");
            }
        }

        boolean manualReviewRequired = warnings.stream().anyMatch(warning ->
                warning.contains("ручной проверки")
                        || warning.contains("OCR")
                        || warning.contains("не включена")
                        || warning.contains("спорной связью")
        );

        BigDecimal averageConfidence = services.isEmpty()
                ? BigDecimal.valueOf(0.42d).setScale(4, RoundingMode.HALF_UP)
                : services.stream()
                .map(BundleServiceFound::confidence)
                .reduce(BigDecimal.ZERO, BigDecimal::add)
                .divide(BigDecimal.valueOf(services.size()), 4, RoundingMode.HALF_UP);

        BundleConfidenceLevel confidenceLevel = resolveConfidenceLevel(
                strict,
                services.size(),
                averageConfidence,
                manualReviewRequired,
                hasReliableLoanContract,
                hasStrongNegativeEvidence
        );

        return new RulesResult(
                services,
                new BundleTotals(Math.max(strict, 0), Math.max(maxPossible, 0)),
                distinct(explanation),
                distinct(warnings),
                confidenceLevel,
                manualReviewRequired,
                averageConfidence
        );
    }

    private BundleConfidenceLevel resolveConfidenceLevel(
            int strict,
            int servicesCount,
            BigDecimal averageConfidence,
            boolean manualReviewRequired,
            boolean hasReliableLoanContract,
            boolean hasStrongNegativeEvidence
    ) {
        if (!manualReviewRequired && strict > 0 && servicesCount > 0 && averageConfidence.compareTo(BigDecimal.valueOf(0.80d)) >= 0) {
            return BundleConfidenceLevel.HIGH;
        }
        if (!manualReviewRequired && servicesCount == 0 && hasReliableLoanContract) {
            return hasStrongNegativeEvidence ? BundleConfidenceLevel.HIGH : BundleConfidenceLevel.MEDIUM;
        }
        if (strict > 0 || servicesCount > 0) {
            return BundleConfidenceLevel.MEDIUM;
        }
        return BundleConfidenceLevel.LOW;
    }

    private int extractFirstAmount(Pattern pattern, String text) {
        if (text == null || text.isBlank()) {
            return 0;
        }
        Matcher matcher = pattern.matcher(text);
        if (!matcher.find()) {
            return 0;
        }
        SafeNumericFieldParser.ParseOutcome parsed = SafeNumericFieldParser.parseMoney(
                matcher.group(0),
                matcher.group(1),
                matcher.group(0),
                null,
                null,
                "refund_rules_amount",
                "refund_rules_engine"
        );
        return parsed.normalizedRubles() == null ? 0 : parsed.normalizedRubles();
    }

    private boolean isServiceDrivenDocument(BundleDocumentType type) {
        return type.trustedServiceDocument() && !type.loanLike();
    }

    private String serviceName(String context) {
        String lower = context.toLowerCase(Locale.ROOT);

        if (lower.contains("velstar")) {
            return lower.contains("vip") ? "Velstar VIP" : "Velstar";
        }
        if (lower.contains("клик it")) {
            return "КЛИК IT";
        }
        if (lower.contains("витамед")) {
            return "ВитаМед";
        }
        if (lower.contains("eqscore")) {
            return "EQScorePlus";
        }
        if (lower.contains("мой доктор онлайн")) {
            return "Мой доктор онлайн";
        }
        if (lower.contains("мой психолог")) {
            return "Мой психолог";
        }
        if (lower.contains("телемед")) {
            return "Телемедицина";
        }
        if (lower.contains("доктор")) {
            return "Медицинская услуга";
        }
        if (lower.contains("юрист") || lower.contains("еюс") || lower.contains("chargeback")) {
            return "Юридическая услуга";
        }
        if (lower.contains("страх")) {
            return "Страхование";
        }
        if (lower.contains("кредитный рейтинг")) {
            return "Кредитный рейтинг";
        }
        if (lower.contains("лиценз") || lower.contains("сервис") || lower.contains("пакет")) {
            return "Дополнительная услуга";
        }
        return "Дополнительная услуга";
    }

    private String mapServiceType(BundleAmountType amountType, String context, BundleDocumentType sourceDocumentType) {
        String normalizedContext = context == null ? "" : context.toLowerCase(Locale.ROOT);
        return switch (amountType) {
            case LICENSE_PRICE, SOFTWARE_FEE -> "software";
            case TARIFF_PRICE -> normalizedContext.contains("телемед")
                    || normalizedContext.contains("доктор")
                    || normalizedContext.contains("психолог") ? "medical"
                    : (normalizedContext.contains("юрид") || normalizedContext.contains("юрист") || normalizedContext.contains("еюс") ? "legal" : "service");
            case SERVICE_PRICE, INSURANCE_FEE -> {
                if (normalizedContext.contains("страх")
                        || sourceDocumentType == BundleDocumentType.INSURANCE_POLICY
                        || sourceDocumentType == BundleDocumentType.INSURANCE_APPLICATION
                        || sourceDocumentType == BundleDocumentType.INSURANCE_KID) {
                    yield "insurance";
                }
                if (normalizedContext.contains("телемед")
                        || normalizedContext.contains("доктор")
                        || normalizedContext.contains("психолог")
                        || sourceDocumentType == BundleDocumentType.MEDICAL_SERVICE_APPLICATION) {
                    yield "medical";
                }
                if (normalizedContext.contains("юрид")
                        || normalizedContext.contains("юрист")
                        || normalizedContext.contains("еюс")
                        || sourceDocumentType == BundleDocumentType.LEGAL_SERVICE_APPLICATION) {
                    yield "legal";
                }
                yield "service";
            }
            case MEDICAL_SERVICE_FEE -> "medical";
            case LEGAL_SERVICE_FEE -> "legal";
            case CREDIT_SCORE_FEE -> "credit_score";
            case SERVICE_FEE -> "service";
            default -> "unknown_refundable";
        };
    }

    private List<String> distinct(List<String> values) {
        return new ArrayList<>(new LinkedHashSet<>(values));
    }

    private boolean shouldReplaceService(BundleServiceFound existing, BundleServiceFound candidate) {
        int priorityCompare = Integer.compare(sourcePriority(existing.sourceDocumentType()), sourcePriority(candidate.sourceDocumentType()));
        if (priorityCompare != 0) {
            return priorityCompare > 0;
        }

        int specificityCompare = Integer.compare(serviceSpecificity(candidate.name()), serviceSpecificity(existing.name()));
        if (specificityCompare != 0) {
            return specificityCompare > 0;
        }

        return candidate.confidence().compareTo(existing.confidence()) > 0;
    }

    private int sourcePriority(BundleDocumentType type) {
        return switch (type) {
            case ADDITIONAL_SERVICES_STATEMENT -> 0;
            case SOFTWARE_LICENSE, SERVICE_CERTIFICATE, INSURANCE_POLICY, INSURANCE_APPLICATION,
                    INSURANCE_KID, MEDICAL_SERVICE_APPLICATION, LEGAL_SERVICE_APPLICATION -> 1;
            case PAYMENT_RECEIPT, RECEIPT, SCREEN_OR_ACCOUNT_SUMMARY, CLAIM, REJECTION_FORM -> 2;
            case LOAN_CONTRACT, MORTGAGE_CONTRACT, CREDIT_CONTRACT -> 3;
            default -> 4;
        };
    }

    private int serviceSpecificity(String name) {
        String normalized = normalizeSemanticToken(name);
        if (normalized.isBlank()) {
            return 0;
        }

        int score = normalized.length();
        if (!"дополнительная услуга".equals(normalized) && !"страхование".equals(normalized)) {
            score += 20;
        }
        if (normalized.contains("телемедицина")
                || normalized.contains("юрист")
                || normalized.contains("velstar")
                || normalized.contains("витамед")
                || normalized.contains("клик it")
                || normalized.contains("cashmed")) {
            score += 20;
        }

        return score;
    }

    private List<BundleServiceFound> collapseGenericSemanticSiblings(List<BundleServiceFound> services) {
        List<BundleServiceFound> collapsed = new ArrayList<>();
        List<BundleServiceFound> ordered = services.stream()
                .sorted(Comparator
                        .comparingInt((BundleServiceFound service) -> serviceSpecificity(service.name())).reversed()
                        .thenComparing(Comparator.comparingInt(BundleServiceFound::amount).reversed()))
                .toList();

        for (BundleServiceFound candidate : ordered) {
            boolean merged = false;

            for (int index = 0; index < collapsed.size(); index++) {
                BundleServiceFound existing = collapsed.get(index);
                if (!sharesSemanticSourceFamily(existing, candidate)) {
                    continue;
                }

                String existingHint = semanticHint(existing.semanticKey());
                String candidateHint = semanticHint(candidate.semanticKey());

                if (existingHint.equals(candidateHint)) {
                    if (shouldReplaceService(existing, candidate)) {
                        collapsed.set(index, candidate);
                    }
                    merged = true;
                    break;
                }

                if (isGenericSemanticHint(existingHint) || isGenericSemanticHint(candidateHint)) {
                    if (shouldReplaceService(existing, candidate)) {
                        collapsed.set(index, candidate);
                    }
                    merged = true;
                    break;
                }
            }

            if (!merged) {
                collapsed.add(candidate);
            }
        }

        return collapsed.stream()
                .sorted(Comparator.comparingInt(BundleServiceFound::amount).reversed())
                .toList();
    }

    private boolean sharesSemanticSourceFamily(BundleServiceFound left, BundleServiceFound right) {
        if (left.amount() != right.amount()) {
            return false;
        }
        if (left.sourceDocumentType() != right.sourceDocumentType()) {
            return false;
        }
        if (!normalizeSemanticToken(left.sourceFileName()).equals(normalizeSemanticToken(right.sourceFileName()))) {
            return false;
        }

        String[] leftParts = splitSemanticKey(left.semanticKey());
        String[] rightParts = splitSemanticKey(right.semanticKey());

        return leftParts[2].equals(rightParts[2]) && leftParts[3].equals(rightParts[3]);
    }

    private boolean isGenericSemanticHint(String hint) {
        return switch (hint) {
            case "", "дополнительная услуга", "медицинская услуга", "юридическая услуга",
                    "страхование", "service", "medical", "legal", "insurance", "software" -> true;
            default -> false;
        };
    }

    private String semanticHint(String semanticKey) {
        return splitSemanticKey(semanticKey)[0];
    }

    private String[] splitSemanticKey(String semanticKey) {
        String normalized = semanticKey == null ? "" : semanticKey;
        String[] parts = normalized.split("\\|", -1);
        String[] normalizedParts = new String[] {"", "", "", ""};
        for (int index = 0; index < normalizedParts.length; index++) {
            normalizedParts[index] = index < parts.length ? parts[index] : "";
        }
        return normalizedParts;
    }

    private String semanticServiceKey(BundleAmountCandidate candidate, String resolvedName, BundleLinkingService.LinkedDocument linkedDocument, String amountFocusedContext) {
        String context = (amountFocusedContext == null ? "" : amountFocusedContext).toLowerCase(Locale.ROOT);
        String providerHint = semanticProviderHint(context, candidate.sourceDocumentType());
        String contractHint = linkedDocument == null
                ? ""
                : normalizeSemanticToken(linkedDocument.document().contractNumber()).replaceFirst("[-_/]\\d{1,4}$", "");
        return semanticServiceHint(context, resolvedName) + "|" + candidate.normalizedValue() + "|" + providerHint + "|" + contractHint;
    }

    private String semanticServiceHint(String context, String resolvedName) {
        if (context.contains("программа коллективного страхования") || (context.contains("коллективн") && context.contains("страх"))) {
            return "collective_insurance";
        }
        if (context.contains("программа страхования")) {
            return "insurance_program";
        }
        if (context.contains("телемедицин")) {
            return "telemedicine";
        }
        if (context.contains("юрист лайт")) {
            return "юрист лайт";
        }
        if (context.contains("мой доктор онлайн")) {
            return "мой доктор онлайн";
        }
        if (context.contains("мой психолог")) {
            return "мой психолог";
        }
        if (context.contains("velstar")) {
            return context.contains("vip") ? "velstar vip" : "velstar";
        }
        if (context.contains("clickservice") || context.contains("клик it")) {
            return context.contains("стандарт") ? "клик it стандарт" : "клик it";
        }
        if (context.contains("витамед")) {
            return "витамед";
        }
        if (context.contains("cashmed")) {
            return "cashmed";
        }
        if (context.contains("eqscore")) {
            return "eqscoreplus";
        }

        Matcher quotedProgramMatcher = QUOTED_PROGRAM_PATTERN.matcher(context);
        if (quotedProgramMatcher.find()) {
            return normalizeSemanticToken(quotedProgramMatcher.group(1));
        }

        Matcher packageMatcher = PACKAGE_PATTERN.matcher(context);
        if (packageMatcher.find()) {
            return normalizeSemanticToken(packageMatcher.group(1));
        }

        return normalizeSemanticToken(resolvedName);
    }

    private String normalizeSemanticToken(String value) {
        if (value == null || value.isBlank()) {
            return "";
        }

        return value.toLowerCase(Locale.ROOT)
                .replace('ё', 'е')
                .replaceAll("[^\\p{L}\\p{Nd}]+", " ")
                .trim()
                .replaceAll("\\s{2,}", " ");
    }

    private String semanticProviderHint(String context, BundleDocumentType sourceDocumentType) {
        if (context.contains("ооо мкк «академическая»") || context.contains("академическая")) {
            return "академическая";
        }
        if (context.contains("страх") || sourceDocumentType == BundleDocumentType.INSURANCE_POLICY
                || sourceDocumentType == BundleDocumentType.INSURANCE_APPLICATION
                || sourceDocumentType == BundleDocumentType.INSURANCE_KID) {
            return "insurance";
        }
        if (context.contains("витамед")) {
            return "витамед";
        }
        if (context.contains("velstar")) {
            return "velstar";
        }
        if (context.contains("клик it") || context.contains("clickservice")) {
            return "клик it";
        }
        return sourceDocumentType.wireValue();
    }

    private String amountFocusedContext(BundleAmountCandidate candidate) {
        List<String> sources = List.of(
                ((candidate.nearbyTextBefore() == null ? "" : candidate.nearbyTextBefore()) + " "
                        + (candidate.rawValue() == null ? "" : candidate.rawValue()) + " "
                        + (candidate.nearbyTextAfter() == null ? "" : candidate.nearbyTextAfter())).trim(),
                candidate.evidenceText() == null ? "" : candidate.evidenceText(),
                candidate.contextText() == null ? "" : candidate.contextText()
        );

        String best = "";
        int bestScore = Integer.MIN_VALUE;

        for (String source : sources) {
            if (source == null || source.isBlank()) {
                continue;
            }

            for (String line : source.split("\\R+")) {
                String normalizedLine = line == null ? "" : line.trim();
                if (normalizedLine.isBlank()) {
                    continue;
                }

                int score = scoreAmountFocusedLine(normalizedLine, candidate);
                if (score > bestScore) {
                    bestScore = score;
                    best = normalizedLine;
                }
            }
        }

        if (!best.isBlank()) {
            return best;
        }

        return candidate.contextText() == null || candidate.contextText().isBlank()
                ? (candidate.evidenceText() == null ? "" : candidate.evidenceText())
                : candidate.contextText();
    }

    private int scoreAmountFocusedLine(String line, BundleAmountCandidate candidate) {
        String normalized = line.toLowerCase(Locale.ROOT);
        int score = 0;

        for (String needle : amountNeedles(candidate)) {
            if (!needle.isBlank() && normalized.contains(needle)) {
                score += 8;
            }
        }

        if (normalized.contains("стоимость") || normalized.contains("тариф") || normalized.contains("программа")) {
            score += 4;
        }
        if (normalized.contains("страх") || normalized.contains("телемед") || normalized.contains("юрист")
                || normalized.contains("лиценз") || normalized.contains("сертификат")) {
            score += 3;
        }
        if (normalized.contains("график платежей") || normalized.contains("полная стоимость") || normalized.contains("сумма займа")) {
            score -= 8;
        }

        return score;
    }

    private List<String> amountNeedles(BundleAmountCandidate candidate) {
        LinkedHashSet<String> needles = new LinkedHashSet<>();
        if (candidate.rawValue() != null && !candidate.rawValue().isBlank()) {
            needles.add(normalizeSemanticToken(candidate.rawValue()));
        }
        if (candidate.normalizedValue() != null && candidate.normalizedValue() > 0) {
            int amount = candidate.normalizedValue();
            needles.add(normalizeSemanticToken(String.valueOf(amount)));
            needles.add(normalizeSemanticToken(String.format(Locale.ROOT, "%d.00", amount)));
            needles.add(normalizeSemanticToken(String.format(Locale.ROOT, "%d,00", amount)));
        }
        return new ArrayList<>(needles);
    }

    public record RulesResult(
            List<BundleServiceFound> servicesFound,
            BundleTotals totals,
            List<String> explanation,
            List<String> warnings,
            BundleConfidenceLevel confidenceLevel,
            boolean manualReviewRequired,
            BigDecimal confidence
    ) {
    }
}
