package com.helpzaim.refund.contractanalysis.service.impl;

import com.fasterxml.jackson.core.type.TypeReference;
import com.fasterxml.jackson.databind.ObjectMapper;
import com.helpzaim.refund.contractanalysis.model.ContractDocumentType;
import com.helpzaim.refund.contractanalysis.model.DocumentTypeClassificationResult;
import com.helpzaim.refund.contractanalysis.service.DocumentTypeClassifier;
import org.slf4j.Logger;
import org.slf4j.LoggerFactory;
import org.springframework.stereotype.Service;

import java.io.IOException;
import java.io.InputStream;
import java.math.BigDecimal;
import java.math.RoundingMode;
import java.util.ArrayList;
import java.util.EnumMap;
import java.util.LinkedHashMap;
import java.util.LinkedHashSet;
import java.util.List;
import java.util.Locale;
import java.util.Map;
import java.util.regex.Pattern;

@Service
public class DocumentTypeClassifierImpl implements DocumentTypeClassifier {

    private static final Logger log = LoggerFactory.getLogger(DocumentTypeClassifierImpl.class);
    private static final String KNOWLEDGE_RESOURCE = "knowledge/document_type_patterns.json";
    private static final BigDecimal UNKNOWN_CONFIDENCE = BigDecimal.valueOf(0.30).setScale(4, RoundingMode.HALF_UP);
    private static final int PRIMARY_SECTION_LENGTH = 18_000;

    private static final Map<ContractDocumentType, List<Pattern>> EXTRA_REGEX_BY_TYPE = Map.of(
            ContractDocumentType.MFO_LOAN, List.of(
                    Pattern.compile("(?iu)договор\\s+потребительского\\s+займа"),
                    Pattern.compile("(?iu)полная\\s+стоимость\\s+займа")
            ),
            ContractDocumentType.BANK_CONSUMER_LOAN, List.of(
                    Pattern.compile("(?iu)договор\\s+потребительского\\s+кредита"),
                    Pattern.compile("(?iu)полная\\s+стоимость\\s+кредита")
            ),
            ContractDocumentType.MORTGAGE, List.of(
                    Pattern.compile("(?iu)договор\\s+ипотечного\\s+кредита"),
                    Pattern.compile("(?iu)предмет\\s+ипотеки")
            ),
            ContractDocumentType.AUTO_LOAN, List.of(
                    Pattern.compile("(?iu)договор\\s+автокредита"),
                    Pattern.compile("(?iu)vin\\s*[:№]?\\s*[a-z0-9]{10,}")
            ),
            ContractDocumentType.CREDIT_CARD, List.of(
                    Pattern.compile("(?iu)договор\\s+о\\s+кредитной\\s+карте"),
                    Pattern.compile("(?iu)кредитный\\s+лимит")
            ),
            ContractDocumentType.INSURANCE_POLICY, List.of(
                    Pattern.compile("(?iu)договор\\s+страхования"),
                    Pattern.compile("(?iu)страховая\\s+премия")
            )
    );

    private final Map<ContractDocumentType, List<String>> patternsByType;

    public DocumentTypeClassifierImpl(ObjectMapper objectMapper) {
        this.patternsByType = loadPatterns(objectMapper);
    }

    @Override
    public DocumentTypeClassificationResult classify(String text) {
        String normalized = normalize(text);
        if (normalized.isBlank()) {
            return new DocumentTypeClassificationResult(
                    ContractDocumentType.UNKNOWN,
                    BigDecimal.ZERO.setScale(4, RoundingMode.HALF_UP),
                    List.of(),
                    Map.of()
            );
        }
        String primarySection = normalized.substring(0, Math.min(normalized.length(), PRIMARY_SECTION_LENGTH));

        Map<ContractDocumentType, BigDecimal> scoreByType = new EnumMap<>(ContractDocumentType.class);
        Map<ContractDocumentType, BigDecimal> primaryScoreByType = new EnumMap<>(ContractDocumentType.class);
        Map<ContractDocumentType, List<String>> matchedKeywordsByType = new EnumMap<>(ContractDocumentType.class);

        for (Map.Entry<ContractDocumentType, List<String>> entry : patternsByType.entrySet()) {
            ContractDocumentType type = entry.getKey();
            List<String> matched = new ArrayList<>();

            ScoreResult fullScore = scoreText(
                    normalized,
                    entry.getValue(),
                    EXTRA_REGEX_BY_TYPE.getOrDefault(type, List.of()),
                    0.20d,
                    0.08d,
                    0.12d,
                    0.14d
            );
            matched.addAll(fullScore.matchedKeywords());

            ScoreResult primaryScore = scoreText(
                    primarySection,
                    entry.getValue(),
                    EXTRA_REGEX_BY_TYPE.getOrDefault(type, List.of()),
                    0.00d,
                    0.11d,
                    0.15d,
                    0.18d
            );
            matched.addAll(primaryScore.matchedKeywords());

            double combinedScore = Math.max(0.0d, Math.min(0.99d, fullScore.score() + primaryScore.score()));
            scoreByType.put(type, BigDecimal.valueOf(combinedScore).setScale(4, RoundingMode.HALF_UP));
            primaryScoreByType.put(type, BigDecimal.valueOf(Math.max(0.0d, Math.min(0.99d, primaryScore.score()))).setScale(4, RoundingMode.HALF_UP));
            matchedKeywordsByType.put(type, List.copyOf(new LinkedHashSet<>(matched)));
        }

        ContractDocumentType bestType = ContractDocumentType.UNKNOWN;
        BigDecimal bestScore = BigDecimal.ZERO;
        for (Map.Entry<ContractDocumentType, BigDecimal> entry : scoreByType.entrySet()) {
            if (entry.getValue().compareTo(bestScore) > 0) {
                bestType = entry.getKey();
                bestScore = entry.getValue();
            }
        }

        if (bestType == ContractDocumentType.INSURANCE_POLICY) {
            ContractDocumentType bestPrimaryLoanType = ContractDocumentType.UNKNOWN;
            BigDecimal bestPrimaryLoanScore = BigDecimal.ZERO;

            for (Map.Entry<ContractDocumentType, BigDecimal> entry : primaryScoreByType.entrySet()) {
                ContractDocumentType type = entry.getKey();
                if (type == ContractDocumentType.INSURANCE_POLICY || type == ContractDocumentType.UNKNOWN) {
                    continue;
                }
                if (entry.getValue().compareTo(bestPrimaryLoanScore) > 0) {
                    bestPrimaryLoanType = type;
                    bestPrimaryLoanScore = entry.getValue();
                }
            }

            BigDecimal insurancePrimaryScore = primaryScoreByType.getOrDefault(ContractDocumentType.INSURANCE_POLICY, BigDecimal.ZERO);
            if (bestPrimaryLoanType != ContractDocumentType.UNKNOWN
                    && bestPrimaryLoanScore.compareTo(BigDecimal.valueOf(0.44d)) >= 0
                    && bestPrimaryLoanScore.subtract(insurancePrimaryScore).compareTo(BigDecimal.valueOf(0.06d)) >= 0) {
                bestType = bestPrimaryLoanType;
                bestScore = scoreByType.getOrDefault(bestPrimaryLoanType, bestPrimaryLoanScore);
            }
        }

        if (bestType == ContractDocumentType.UNKNOWN || bestScore.compareTo(BigDecimal.valueOf(0.42d)) < 0) {
            return new DocumentTypeClassificationResult(
                    ContractDocumentType.UNKNOWN,
                    UNKNOWN_CONFIDENCE,
                    List.of(),
                    Map.copyOf(scoreByType)
            );
        }

        List<String> matchedKeywords = matchedKeywordsByType.getOrDefault(bestType, List.of());
        LinkedHashSet<String> uniqueMatched = new LinkedHashSet<>(matchedKeywords);
        log.debug("Document type classified: type={}, confidence={}, keywords={}", bestType, bestScore, uniqueMatched);

        return new DocumentTypeClassificationResult(
                bestType,
                bestScore,
                List.copyOf(uniqueMatched),
                Map.copyOf(scoreByType)
        );
    }

    private ScoreResult scoreText(
            String text,
            List<String> keywords,
            List<Pattern> regexes,
            double baseScore,
            double shortKeywordWeight,
            double longKeywordWeight,
            double regexWeight
    ) {
        List<String> matched = new ArrayList<>();
        double score = baseScore;

        for (String keyword : keywords) {
            if (text.contains(keyword)) {
                matched.add(keyword);
                score += keyword.length() >= 12 ? longKeywordWeight : shortKeywordWeight;
            }
        }

        for (Pattern pattern : regexes) {
            if (pattern.matcher(text).find()) {
                score += regexWeight;
            }
        }

        return new ScoreResult(score, List.copyOf(new LinkedHashSet<>(matched)));
    }

    private Map<ContractDocumentType, List<String>> loadPatterns(ObjectMapper objectMapper) {
        try (InputStream in = Thread.currentThread().getContextClassLoader().getResourceAsStream(KNOWLEDGE_RESOURCE)) {
            if (in == null) {
                throw new IllegalStateException("Document type pattern knowledge file is missing: " + KNOWLEDGE_RESOURCE);
            }

            Map<String, List<String>> raw = objectMapper.readValue(in, new TypeReference<>() {
            });
            Map<ContractDocumentType, List<String>> result = new EnumMap<>(ContractDocumentType.class);

            for (Map.Entry<String, List<String>> entry : raw.entrySet()) {
                ContractDocumentType type = parseType(entry.getKey());
                if (type == ContractDocumentType.UNKNOWN || entry.getValue() == null) {
                    continue;
                }
                LinkedHashSet<String> normalized = new LinkedHashSet<>();
                for (String keyword : entry.getValue()) {
                    if (keyword == null || keyword.isBlank()) {
                        continue;
                    }
                    normalized.add(keyword.trim().toLowerCase(Locale.ROOT));
                }
                if (!normalized.isEmpty()) {
                    result.put(type, List.copyOf(normalized));
                }
            }
            if (result.isEmpty()) {
                throw new IllegalStateException("No valid document type patterns in knowledge file");
            }
            log.info("Document type patterns loaded: {}", result.keySet());
            return Map.copyOf(result);
        } catch (IOException e) {
            throw new IllegalStateException("Cannot load document type patterns: " + KNOWLEDGE_RESOURCE, e);
        }
    }

    private ContractDocumentType parseType(String raw) {
        if (raw == null || raw.isBlank()) {
            return ContractDocumentType.UNKNOWN;
        }
        try {
            return ContractDocumentType.valueOf(raw.trim().toUpperCase(Locale.ROOT));
        } catch (IllegalArgumentException ex) {
            return ContractDocumentType.UNKNOWN;
        }
    }

    private String normalize(String text) {
        if (text == null || text.isBlank()) {
            return "";
        }
        return text
                .toLowerCase(Locale.ROOT)
                .replace('\u00A0', ' ')
                .replace('\u2007', ' ')
                .replace('\u202F', ' ')
                .replaceAll("[\\t\\x0B\\f\\r]+", " ")
                .replaceAll(" +", " ")
                .replaceAll("\\n{3,}", "\n\n")
                .trim();
    }

    private record ScoreResult(double score, List<String> matchedKeywords) {
    }
}
