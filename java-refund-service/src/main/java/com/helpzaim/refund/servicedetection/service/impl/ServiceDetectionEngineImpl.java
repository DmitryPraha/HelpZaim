package com.helpzaim.refund.servicedetection.service.impl;

import com.helpzaim.refund.servicedetection.model.DetectedService;
import com.helpzaim.refund.servicedetection.model.ServiceConsentStatus;
import com.helpzaim.refund.servicedetection.model.ServiceDetectionResult;
import com.helpzaim.refund.servicedetection.service.ServiceDetectionEngine;
import com.helpzaim.refund.servicedetection.service.ServicePatternRepository;
import org.slf4j.Logger;
import org.slf4j.LoggerFactory;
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
import java.util.Optional;
import java.util.regex.Matcher;
import java.util.regex.Pattern;

@Service
public class ServiceDetectionEngineImpl implements ServiceDetectionEngine {

    private static final Logger log = LoggerFactory.getLogger(ServiceDetectionEngineImpl.class);

    private static final int AMOUNT_SEARCH_WINDOW = 260;
    private static final int INSURANCE_AMOUNT_SEARCH_WINDOW = 170;
    private static final int PARAGRAPH_SCAN_MAX = 2_500;
    private static final int CONTEXT_PREVIEW_MAX = 260;
    private static final BigDecimal MIN_REASONABLE_AMOUNT = BigDecimal.valueOf(50);
    private static final BigDecimal MAX_REASONABLE_AMOUNT = BigDecimal.valueOf(500_000);

    private static final Pattern AMOUNT_WITH_RUBLE_PATTERN = Pattern.compile(
            "(?iu)(\\d+[\\d\\s]*(?:[.,]\\d{1,2})?)\\s*(?:\\([^)]{1,120}\\))?\\s*(?:руб|руб\\.|рублей|р\\b)"
    );
    private static final Pattern AMOUNT_WITH_MARKER_PATTERN = Pattern.compile(
            "(?iu)(?:стоимость\\s+услуги|стоимость(?:\\s+составляет|\\s+со\\s*ставляет)?|в\\s+размере|сумма|плата|размер\\s+оплаты)\\s*[:\\-]?\\s*(\\d+[\\d\\s]*(?:[.,]\\d{1,2})?)\\s*(?:\\([^)]{1,120}\\))?\\s*(?:руб|руб\\.|рублей|р\\b)?"
    );
    private static final Pattern EXPLICIT_PRICE_CLAUSE_PATTERN = Pattern.compile(
            "(?iu)стоимость(?:\\s+составляет|\\s+со\\s*ставляет)?\\s*[:\\-]?\\s*(\\d+[\\d\\s]*(?:[.,]\\d{1,2})?)\\s*(?:\\([^)]{1,120}\\))?\\s*(?:руб|руб\\.|рублей|р\\b)"
    );
    private static final Pattern LIST_ITEM_BOUNDARY_PATTERN = Pattern.compile("(?m)^\\d+[.)]?\\s+");

    private static final List<String> CONTEXT_MARKERS = List.of(
            "дополнительные услуги",
            "дополнительные сервисы",
            "стоимость услуги",
            "подключение к программе",
            "подключение к сервису",
            "подключение к пакету",
            "заявление о подключении",
            "услуги партнера",
            "сервисные услуги"
    );

    private static final List<String> AMOUNT_SIGNAL_MARKERS = List.of(
            "стоимость",
            "в размере",
            "сумма",
            "плата",
            "стоимость услуги",
            "размер оплаты"
    );

    private static final List<String> STRONG_AMOUNT_SIGNAL_MARKERS = List.of(
            "стоимость",
            "премия",
            "оплата",
            "абонентская плата",
            "стоимость услуги"
    );

    private static final List<String> INSURANCE_COVERAGE_MARKERS = List.of(
            "страховая сумма",
            "страховых выплат",
            "страховой выплаты",
            "размер страховых выплат"
    );

    private static final Pattern SERVICE_TITLE_PATTERN = Pattern.compile(
            "(?iu)(?:подключен\\S*\\s+к|к\\s+тариф(?:у|ному\\s+плану)|тариф(?:у|ный\\s+план))\\s*[«\"]([^»\"\\n]{3,180})[»\"]"
    );
    private static final Pattern CONNECTED_SERVICE_PATTERN = Pattern.compile(
            "(?ius)подключен\\S*\\s+к\\s+(.{3,260}?)(?:\\s+в\\s+соответствии|\\s+стоимость)"
    );
    private static final Pattern QUOTED_TITLE_PATTERN = Pattern.compile("(?u)[«\"]([^»\"\\n]{3,180})[»\"]");

    private final ServicePatternRepository patternRepository;

    public ServiceDetectionEngineImpl(ServicePatternRepository patternRepository) {
        this.patternRepository = patternRepository;
    }

    @Override
    public ServiceDetectionResult detect(String rawText) {
        String normalized = normalize(rawText);
        if (normalized.isBlank()) {
            return new ServiceDetectionResult(List.of(), BigDecimal.ZERO.setScale(2, RoundingMode.HALF_UP), BigDecimal.ZERO, List.of());
        }

        List<ServicePatternRepository.ServicePattern> patterns = patternRepository.flattenedPatterns().stream()
                .sorted(Comparator.comparingInt((ServicePatternRepository.ServicePattern pattern) -> pattern.phrase().length()).reversed())
                .toList();

        List<String> contextSignals = detectContextSignals(normalized);
        Map<String, Candidate> deduplicated = new LinkedHashMap<>();

        for (ServicePatternRepository.ServicePattern pattern : patterns) {
            int fromIndex = 0;
            while (fromIndex < normalized.length()) {
                int position = normalized.indexOf(pattern.phrase(), fromIndex);
                if (position < 0) {
                    break;
                }
                fromIndex = position + pattern.phrase().length();

                TextBlock paragraph = extractParagraph(normalized, position);
                boolean paragraphInServiceContext = containsAny(paragraph.text(), CONTEXT_MARKERS);
                Optional<AmountMatch> amountMatch = findNearestAmount(
                        pattern,
                        normalized,
                        position,
                        pattern.phrase().length(),
                        paragraph,
                        paragraphInServiceContext
                );
                if (amountMatch.isEmpty()) {
                    continue;
                }

                AmountMatch amount = amountMatch.get();
                String resolvedName = resolveServiceName(
                        pattern,
                        paragraph,
                        position - paragraph.start(),
                        amount.absolutePosition() - paragraph.start()
                );
                String context = abbreviate(paragraph.text(), CONTEXT_PREVIEW_MAX);
                String dedupKey = buildDedupKey(pattern.type(), amount.amount(), amount.absolutePosition());

                Candidate newCandidate = new Candidate(
                        new DetectedService(
                                resolvedName,
                                pattern.type(),
                                amount.amount(),
                                context,
                                position,
                                ServiceConsentStatus.UNKNOWN
                        ),
                        scoreCandidate(paragraphInServiceContext, amount)
                );

                Candidate existing = deduplicated.get(dedupKey);
                if (existing == null || newCandidate.score().compareTo(existing.score()) > 0) {
                    deduplicated.put(dedupKey, newCandidate);
                }
            }
        }

        List<Candidate> sortedCandidates = deduplicated.values().stream()
                .sorted(Comparator.comparingInt(candidate -> candidate.service().position()))
                .toList();
        List<Candidate> explicitPricedCandidates = detectExplicitPricedServices(normalized);
        List<Candidate> semanticCandidates = deduplicateSemantically(
                explicitPricedCandidates.isEmpty() ? sortedCandidates : explicitPricedCandidates
        );

        List<DetectedService> services = semanticCandidates.stream()
                .map(Candidate::service)
                .toList();

        BigDecimal total = calculateTotal(services);
        BigDecimal confidence = calculateConfidence(semanticCandidates, contextSignals);

        log.info("Service detection completed: services={}, totalAmount={}, confidence={}, contextSignals={}",
                services.size(), total, confidence, contextSignals);

        return new ServiceDetectionResult(services, total, confidence, contextSignals);
    }

    private Optional<AmountMatch> findNearestAmount(
            ServicePatternRepository.ServicePattern pattern,
            String normalized,
            int keywordPosition,
            int keywordLength,
            TextBlock paragraph,
            boolean paragraphInServiceContext
    ) {
        boolean insuranceType = isInsuranceType(pattern.type());
        int windowSize = insuranceType ? INSURANCE_AMOUNT_SEARCH_WINDOW : AMOUNT_SEARCH_WINDOW;
        int start = Math.max(0, keywordPosition - windowSize);
        int end = Math.min(normalized.length(), keywordPosition + keywordLength + windowSize);
        String window = normalized.substring(start, end);

        List<AmountMatch> candidates = new ArrayList<>();
        collectAmounts(pattern.type(), window, start, keywordPosition, true, false, paragraphInServiceContext, candidates);
        collectMarkerAmounts(pattern.type(), window, start, keywordPosition, paragraphInServiceContext, candidates);

        if (candidates.isEmpty()) {
            TextBlock lineBlock = extractLineBlock(normalized, keywordPosition);
            String keywordLine = lineBlock.text();
            if (isTableLikeLine(keywordLine)) {
                collectAmounts(pattern.type(), keywordLine, lineBlock.start(),
                        keywordPosition, true, true, paragraphInServiceContext, candidates);
                collectMarkerAmounts(pattern.type(), keywordLine, lineBlock.start(),
                        keywordPosition, paragraphInServiceContext, candidates);
            }
        }

        if (candidates.isEmpty()) {
            String paragraphText = paragraph.text();
            if (looksLikeTableBlock(paragraphText)) {
                collectAmounts(pattern.type(), paragraphText, paragraph.start(), keywordPosition, true, true, paragraphInServiceContext, candidates);
                collectMarkerAmounts(pattern.type(), paragraphText, paragraph.start(), keywordPosition, paragraphInServiceContext, candidates);
            }
        }

        if (candidates.isEmpty()
                && !insuranceType
                && paragraphInServiceContext
                && paragraph.text().length() <= PARAGRAPH_SCAN_MAX) {
            collectAmounts(pattern.type(), paragraph.text(), paragraph.start(), keywordPosition, true, false, paragraphInServiceContext, candidates);
            collectMarkerAmounts(pattern.type(), paragraph.text(), paragraph.start(), keywordPosition, paragraphInServiceContext, candidates);
        }

        return candidates.stream().min(Comparator
                .comparing(AmountMatch::hasContextSignal).reversed()
                .thenComparing(AmountMatch::hasRubleUnit).reversed()
                .thenComparing(AmountMatch::absolutePosition)
                .thenComparingInt(AmountMatch::distance)
        );
    }

    private void collectAmounts(
            String serviceType,
            String source,
            int absoluteOffset,
            int keywordPosition,
            boolean checkAmountSignals,
            boolean fromTable,
            boolean paragraphInServiceContext,
            List<AmountMatch> target
    ) {
        Matcher matcher = AMOUNT_WITH_RUBLE_PATTERN.matcher(source);
        while (matcher.find()) {
            BigDecimal amount = parseAmount(matcher.group(1));
            if (amount == null) {
                continue;
            }
            int absolutePosition = absoluteOffset + matcher.start();
            boolean hasAmountSignal = !checkAmountSignals || hasAmountSignal(source, matcher.start(), matcher.end());
            boolean hasStrongSignal = !checkAmountSignals || hasStrongAmountSignal(source, matcher.start(), matcher.end());
            boolean coverageAmount = looksLikeInsuranceCoverageAmount(source, matcher.start(), matcher.end());
            if (coverageAmount && !hasStrongSignal) {
                continue;
            }
            if (isInsuranceType(serviceType) && !hasStrongSignal) {
                continue;
            }
            if (!hasAmountSignal && !paragraphInServiceContext && !fromTable) {
                continue;
            }
            boolean hasContextSignal = paragraphInServiceContext || hasAmountSignal;
            target.add(new AmountMatch(
                    amount,
                    Math.abs(absolutePosition - keywordPosition),
                    absolutePosition,
                    true,
                    fromTable,
                    hasContextSignal
            ));
        }
    }

    private void collectMarkerAmounts(
            String serviceType,
            String source,
            int absoluteOffset,
            int keywordPosition,
            boolean paragraphInServiceContext,
            List<AmountMatch> target
    ) {
        Matcher matcher = AMOUNT_WITH_MARKER_PATTERN.matcher(source);
        while (matcher.find()) {
            BigDecimal amount = parseAmount(matcher.group(1));
            if (amount == null) {
                continue;
            }
            if (isInsuranceType(serviceType) && looksLikeInsuranceCoverageAmount(source, matcher.start(), matcher.end())) {
                continue;
            }
            boolean hasRubleUnit = matcher.group(0).contains("руб") || matcher.group(0).contains("р ");
            if (!hasRubleUnit && !paragraphInServiceContext) {
                continue;
            }
            int absolutePosition = absoluteOffset + matcher.start(1);
            boolean hasContextSignal = paragraphInServiceContext || hasAmountSignal(source, matcher.start(), matcher.end());
            target.add(new AmountMatch(
                    amount,
                    Math.abs(absolutePosition - keywordPosition),
                    absolutePosition,
                    hasRubleUnit,
                    false,
                    hasContextSignal
            ));
        }
    }

    private BigDecimal parseAmount(String rawAmount) {
        if (rawAmount == null || rawAmount.isBlank()) {
            return null;
        }
        String cleaned = rawAmount
                .replace('\u00A0', ' ')
                .replaceAll("[^\\d,\\. ]", "")
                .replace(" ", "");
        if (cleaned.isBlank()) {
            return null;
        }

        if (cleaned.contains(",") && cleaned.contains(".")) {
            if (cleaned.lastIndexOf(',') > cleaned.lastIndexOf('.')) {
                cleaned = cleaned.replace(".", "").replace(',', '.');
            } else {
                cleaned = cleaned.replace(",", "");
            }
        } else if (cleaned.contains(",")) {
            cleaned = cleaned.replace(',', '.');
        }

        try {
            BigDecimal amount = new BigDecimal(cleaned).setScale(2, RoundingMode.HALF_UP);
            if (amount.compareTo(MIN_REASONABLE_AMOUNT) < 0 || amount.compareTo(MAX_REASONABLE_AMOUNT) > 0) {
                return null;
            }
            return amount;
        } catch (NumberFormatException ex) {
            return null;
        }
    }

    private TextBlock extractParagraph(String text, int position) {
        int start = findParagraphStart(text, position);
        int end = findParagraphEnd(text, position);
        String paragraph = text.substring(start, end).trim();
        return new TextBlock(start, end, paragraph);
    }

    private int findParagraphStart(String text, int position) {
        int index = text.lastIndexOf("\n\n", Math.max(0, position));
        if (index < 0) {
            return 0;
        }
        return index + 2;
    }

    private int findParagraphEnd(String text, int position) {
        int index = text.indexOf("\n\n", Math.max(0, position));
        if (index < 0) {
            return text.length();
        }
        return index;
    }

    private String extractLine(String text, int position) {
        return extractLineBlock(text, position).text();
    }

    private TextBlock extractLineBlock(String text, int position) {
        int lineStart = text.lastIndexOf('\n', Math.max(0, position));
        int lineEnd = text.indexOf('\n', Math.max(0, position));
        int start = lineStart < 0 ? 0 : lineStart + 1;
        int end = lineEnd < 0 ? text.length() : lineEnd;
        String line = text.substring(start, end).trim();
        return new TextBlock(start, end, line);
    }

    private boolean containsAny(String text, List<String> terms) {
        if (text == null || text.isBlank()) {
            return false;
        }
        for (String term : terms) {
            if (text.contains(term)) {
                return true;
            }
        }
        return false;
    }

    private boolean hasAmountSignal(String source, int matchStart, int matchEnd) {
        int start = Math.max(0, matchStart - 40);
        int end = Math.min(source.length(), matchEnd + 20);
        String around = source.substring(start, end);
        return containsAny(around, AMOUNT_SIGNAL_MARKERS);
    }

    private boolean hasStrongAmountSignal(String source, int matchStart, int matchEnd) {
        int start = Math.max(0, matchStart - 45);
        int end = Math.min(source.length(), matchEnd + 25);
        String around = source.substring(start, end);
        return containsAny(around, STRONG_AMOUNT_SIGNAL_MARKERS);
    }

    private boolean looksLikeInsuranceCoverageAmount(String source, int matchStart, int matchEnd) {
        int start = Math.max(0, matchStart - 70);
        int end = Math.min(source.length(), matchEnd + 25);
        String around = source.substring(start, end);
        return containsAny(around, INSURANCE_COVERAGE_MARKERS);
    }

    private boolean isTableLikeLine(String line) {
        if (line == null || line.isBlank()) {
            return false;
        }
        return line.contains("|")
                || line.contains("\t")
                || line.matches(".*\\s{2,}.*\\d+[\\d\\s.,]*(?:руб|руб\\.|рублей|р\\b)?.*");
    }

    private boolean looksLikeTableBlock(String paragraph) {
        if (paragraph == null || paragraph.isBlank()) {
            return false;
        }
        long lineCount = paragraph.lines().count();
        if (lineCount < 2) {
            return false;
        }
        long tableLikeLines = paragraph.lines().filter(this::isTableLikeLine).count();
        return tableLikeLines >= 1;
    }

    private String resolveServiceName(
            ServicePatternRepository.ServicePattern pattern,
            TextBlock paragraph,
            int keywordPositionInParagraph,
            int amountPositionInParagraph
    ) {
        String paragraphText = paragraph.text();
        if (paragraphText == null || paragraphText.isBlank()) {
            return pattern.phrase();
        }

        int anchor = Math.max(0, Math.min(keywordPositionInParagraph, amountPositionInParagraph));
        int windowStart = Math.max(0, anchor - 260);
        int windowEnd = Math.min(paragraphText.length(), Math.max(keywordPositionInParagraph, amountPositionInParagraph) + 260);
        String localWindow = paragraphText.substring(windowStart, windowEnd);

        Matcher titledMatcher = SERVICE_TITLE_PATTERN.matcher(localWindow);
        String bestTitle = null;
        int bestDistance = Integer.MAX_VALUE;
        while (titledMatcher.find()) {
            String candidate = cleanServiceName(titledMatcher.group(1));
            if (looksLikeNoiseServiceName(candidate)) {
                continue;
            }
            int distance = Math.abs((windowStart + titledMatcher.start(1)) - anchor);
            if (distance < bestDistance) {
                bestTitle = candidate;
                bestDistance = distance;
            }
        }
        if (bestTitle != null) {
            return bestTitle;
        }

        Matcher connectedMatcher = CONNECTED_SERVICE_PATTERN.matcher(localWindow);
        while (connectedMatcher.find()) {
            String candidate = cleanServiceName(connectedMatcher.group(1));
            if (looksLikeNoiseServiceName(candidate)) {
                continue;
            }
            int distance = Math.abs((windowStart + connectedMatcher.start(1)) - anchor);
            if (distance < bestDistance) {
                bestTitle = candidate;
                bestDistance = distance;
            }
        }
        if (bestTitle != null) {
            return bestTitle;
        }

        Matcher quotedMatcher = QUOTED_TITLE_PATTERN.matcher(localWindow);
        while (quotedMatcher.find()) {
            String candidate = cleanServiceName(quotedMatcher.group(1));
            if (looksLikeNoiseServiceName(candidate)) {
                continue;
            }
            int distance = Math.abs((windowStart + quotedMatcher.start(1)) - anchor);
            if (distance < bestDistance) {
                bestTitle = candidate;
                bestDistance = distance;
            }
        }
        if (bestTitle != null) {
            return bestTitle;
        }

        return cleanServiceName(pattern.phrase());
    }

    private List<Candidate> deduplicateSemantically(List<Candidate> candidates) {
        Map<String, Candidate> bySemanticKey = new LinkedHashMap<>();
        for (Candidate candidate : candidates) {
            String key = buildSemanticKey(candidate.service());
            Candidate existing = bySemanticKey.get(key);
            if (existing == null || candidate.score().compareTo(existing.score()) > 0) {
                bySemanticKey.put(key, candidate);
            }
        }
        return bySemanticKey.values().stream()
                .sorted(Comparator.comparingInt(candidate -> candidate.service().position()))
                .toList();
    }

    private List<String> detectContextSignals(String normalizedText) {
        LinkedHashSet<String> found = new LinkedHashSet<>();
        for (String marker : CONTEXT_MARKERS) {
            if (normalizedText.contains(marker)) {
                found.add(marker);
            }
        }
        return new ArrayList<>(found);
    }

    private List<Candidate> detectExplicitPricedServices(String normalizedText) {
        List<Candidate> candidates = new ArrayList<>();
        Matcher matcher = EXPLICIT_PRICE_CLAUSE_PATTERN.matcher(normalizedText);
        while (matcher.find()) {
            BigDecimal amount = parseAmount(matcher.group(1));
            if (amount == null) {
                continue;
            }

            TextBlock itemBlock = extractServiceItemBlock(normalizedText, matcher.start());
            String serviceName = resolveExplicitServiceName(itemBlock, matcher.start() - itemBlock.start());
            if (looksLikeNoiseServiceName(serviceName)) {
                continue;
            }

            String resolvedType = resolveServiceType(serviceName, itemBlock.text());
            if (resolvedType == null) {
                continue;
            }

            candidates.add(new Candidate(
                    new DetectedService(
                            serviceName,
                            resolvedType,
                            amount,
                            abbreviate(itemBlock.text(), CONTEXT_PREVIEW_MAX),
                            matcher.start(),
                            ServiceConsentStatus.UNKNOWN
                    ),
                    BigDecimal.valueOf(0.94d).setScale(4, RoundingMode.HALF_UP)
            ));
        }
        return candidates;
    }

    private TextBlock extractServiceItemBlock(String text, int position) {
        TextBlock paragraph = extractParagraph(text, position);
        Matcher matcher = LIST_ITEM_BOUNDARY_PATTERN.matcher(text);

        int blockStart = paragraph.start();
        int blockEnd = paragraph.end();
        int candidateStart = -1;

        while (matcher.find()) {
            if (matcher.start() >= position) {
                blockEnd = Math.min(blockEnd, matcher.start());
                break;
            }
            if (matcher.start() >= paragraph.start() && matcher.start() < paragraph.end()) {
                candidateStart = matcher.start();
            }
        }

        if (candidateStart >= 0) {
            blockStart = candidateStart;
        }

        String blockText = text.substring(blockStart, blockEnd).trim();
        return new TextBlock(blockStart, blockEnd, blockText);
    }

    private String resolveExplicitServiceName(TextBlock paragraph, int amountPositionInParagraph) {
        String paragraphText = paragraph.text();
        if (paragraphText == null || paragraphText.isBlank()) {
            return "";
        }

        int windowStart = Math.max(0, amountPositionInParagraph - 900);
        int windowEnd = Math.min(paragraphText.length(), amountPositionInParagraph + 160);
        String localWindow = paragraphText.substring(windowStart, windowEnd);

        Matcher titledMatcher = SERVICE_TITLE_PATTERN.matcher(localWindow);
        String bestTitle = null;
        int bestDistance = Integer.MAX_VALUE;
        while (titledMatcher.find()) {
            String candidate = cleanServiceName(titledMatcher.group(1));
            if (looksLikeNoiseServiceName(candidate)) {
                continue;
            }
            int distance = Math.abs((windowStart + titledMatcher.start(1)) - amountPositionInParagraph);
            if (distance < bestDistance) {
                bestTitle = candidate;
                bestDistance = distance;
            }
        }
        if (bestTitle != null) {
            return bestTitle;
        }

        Matcher connectedMatcher = CONNECTED_SERVICE_PATTERN.matcher(localWindow);
        while (connectedMatcher.find()) {
            String candidate = cleanServiceName(connectedMatcher.group(1));
            if (looksLikeNoiseServiceName(candidate)) {
                continue;
            }
            int distance = Math.abs((windowStart + connectedMatcher.start(1)) - amountPositionInParagraph);
            if (distance < bestDistance) {
                bestTitle = candidate;
                bestDistance = distance;
            }
        }
        if (bestTitle != null) {
            return bestTitle;
        }

        Matcher quotedMatcher = QUOTED_TITLE_PATTERN.matcher(localWindow);
        while (quotedMatcher.find()) {
            String candidate = cleanServiceName(quotedMatcher.group(1));
            if (looksLikeNoiseServiceName(candidate)) {
                continue;
            }
            int distance = Math.abs((windowStart + quotedMatcher.start(1)) - amountPositionInParagraph);
            if (distance < bestDistance) {
                bestTitle = candidate;
                bestDistance = distance;
            }
        }

        return bestTitle == null ? "" : bestTitle;
    }

    private String resolveServiceType(String serviceName, String context) {
        String sample = normalize(serviceName + "\n" + (context == null ? "" : context));
        String resolvedType = null;
        int bestPhraseLength = -1;
        for (ServicePatternRepository.ServicePattern pattern : patternRepository.flattenedPatterns()) {
            if (!sample.contains(pattern.phrase())) {
                continue;
            }
            if (pattern.phrase().length() > bestPhraseLength) {
                resolvedType = pattern.type();
                bestPhraseLength = pattern.phrase().length();
            }
        }
        return resolvedType;
    }

    private String buildDedupKey(String type, BigDecimal amount, int absolutePosition) {
        return type + "|" + amount + "|" + absolutePosition;
    }

    private String buildSemanticKey(DetectedService service) {
        return normalizeServiceKey(service.type())
                + "|"
                + normalizeServiceKey(service.name())
                + "|"
                + (service.amount() == null ? "0" : service.amount().stripTrailingZeros().toPlainString());
    }

    private String normalizeServiceKey(String value) {
        if (value == null || value.isBlank()) {
            return "";
        }
        return value.toLowerCase(Locale.ROOT)
                .replace('ё', 'е')
                .replaceAll("[^\\p{L}\\d]+", " ")
                .replaceAll("\\s{2,}", " ")
                .trim();
    }

    private String cleanServiceName(String value) {
        if (value == null || value.isBlank()) {
            return "";
        }
        return value
                .replaceAll("[\\n\\r\\t]+", " ")
                .replaceAll("\\s{2,}", " ")
                .replaceAll("^[«\"' ]+|[»\"' ]+$", "")
                .trim();
    }

    private boolean looksLikeNoiseServiceName(String value) {
        if (value == null || value.isBlank()) {
            return true;
        }
        String normalized = normalizeServiceKey(value);
        if (normalized.length() < 3) {
            return true;
        }
        return normalized.contains("ооо")
                || normalized.contains("ао")
                || normalized.contains("пао")
                || normalized.contains("сайт")
                || normalized.contains("инн")
                || normalized.contains("огрн")
                || normalized.contains("https")
                || normalized.contains("web zaim")
                || normalized.contains("альфа партнер")
                || normalized.contains("вск")
                || normalized.contains("д2 страхование");
    }

    private boolean isInsuranceType(String serviceType) {
        return "insurance".equalsIgnoreCase(serviceType);
    }

    private BigDecimal scoreCandidate(boolean inServiceContext, AmountMatch amountMatch) {
        double score = 0.45d;
        if (amountMatch.hasRubleUnit()) {
            score += 0.18d;
        }
        if (amountMatch.hasContextSignal()) {
            score += 0.20d;
        }
        if (inServiceContext) {
            score += 0.10d;
        }
        if (amountMatch.fromTable()) {
            score += 0.07d;
        }
        score = Math.max(0.0d, Math.min(0.99d, score));
        return BigDecimal.valueOf(score).setScale(4, RoundingMode.HALF_UP);
    }

    private BigDecimal calculateTotal(List<DetectedService> services) {
        BigDecimal total = BigDecimal.ZERO;
        for (DetectedService service : services) {
            if (service.amount() != null) {
                total = total.add(service.amount());
            }
        }
        return total.setScale(2, RoundingMode.HALF_UP);
    }

    private BigDecimal calculateConfidence(List<Candidate> candidates, List<String> contextSignals) {
        if (candidates.isEmpty()) {
            return BigDecimal.ZERO.setScale(4, RoundingMode.HALF_UP);
        }

        BigDecimal scoreSum = BigDecimal.ZERO;
        for (Candidate candidate : candidates) {
            scoreSum = scoreSum.add(candidate.score());
        }
        BigDecimal average = scoreSum.divide(BigDecimal.valueOf(candidates.size()), 4, RoundingMode.HALF_UP);
        if (!contextSignals.isEmpty()) {
            average = average.add(BigDecimal.valueOf(Math.min(0.05d, contextSignals.size() * 0.01d)));
        }
        if (average.compareTo(BigDecimal.valueOf(0.99d)) > 0) {
            average = BigDecimal.valueOf(0.99d);
        }
        return average.setScale(4, RoundingMode.HALF_UP);
    }

    private String abbreviate(String text, int maxLength) {
        if (text == null) {
            return null;
        }
        String normalized = text.replaceAll("\\s+", " ").trim();
        if (normalized.length() <= maxLength) {
            return normalized;
        }
        return normalized.substring(0, maxLength).trim();
    }

    private String normalize(String text) {
        if (text == null || text.isBlank()) {
            return "";
        }
        String normalized = text
                .toLowerCase(Locale.ROOT)
                .replace('\u00A0', ' ')
                .replace('\u2007', ' ')
                .replace('\u202F', ' ')
                .replace('₽', ' ')
                .replaceAll("(?iu)рублей", "руб")
                .replaceAll("(?iu)руб\\.", "руб")
                .replaceAll("[\\t\\x0B\\f\\r]+", " ")
                .replaceAll(" +", " ")
                .replaceAll(" *\\n *", "\n")
                .replaceAll("\\n{3,}", "\n\n")
                .trim();
        return normalized;
    }

    private record TextBlock(int start, int end, String text) {
    }

    private record AmountMatch(
            BigDecimal amount,
            int distance,
            int absolutePosition,
            boolean hasRubleUnit,
            boolean fromTable,
            boolean hasContextSignal
    ) {
    }

    private record Candidate(DetectedService service, BigDecimal score) {
    }
}
