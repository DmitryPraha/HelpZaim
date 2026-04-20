package com.helpzaim.refund.contractanalysis.service.impl;

import com.fasterxml.jackson.core.JsonProcessingException;
import com.fasterxml.jackson.databind.ObjectMapper;
import com.helpzaim.refund.common.enums.CompanyType;
import com.helpzaim.refund.common.util.DomainNormalizer;
import com.helpzaim.refund.contractanalysis.model.ContractFieldExtractionResult;
import com.helpzaim.refund.contractanalysis.model.CoolingPeriodResult;
import com.helpzaim.refund.contractanalysis.model.ContractAnalysisResult;
import com.helpzaim.refund.contractanalysis.model.DocumentTypeClassificationResult;
import com.helpzaim.refund.contractanalysis.model.structured.CompanyData;
import com.helpzaim.refund.contractanalysis.service.ContractFieldExtractor;
import com.helpzaim.refund.contractanalysis.service.CoolingPeriodCalculator;
import com.helpzaim.refund.contractanalysis.service.CompanyResolver;
import com.helpzaim.refund.contractanalysis.service.ContractAnalysisService;
import com.helpzaim.refund.contractanalysis.service.DocumentTypeClassifier;
import com.helpzaim.refund.knowledge.service.RefundStatisticsService;
import com.helpzaim.refund.servicedetection.model.DetectedService;
import com.helpzaim.refund.servicedetection.model.ServiceDetectionResult;
import com.helpzaim.refund.servicedetection.service.ServiceDetectionEngine;
import opennlp.tools.namefind.NameFinderME;
import opennlp.tools.namefind.TokenNameFinderModel;
import opennlp.tools.tokenize.SimpleTokenizer;
import opennlp.tools.util.Span;
import org.slf4j.Logger;
import org.slf4j.LoggerFactory;
import org.springframework.stereotype.Service;

import java.io.IOException;
import java.io.InputStream;
import java.math.BigDecimal;
import java.math.RoundingMode;
import java.time.LocalDate;
import java.time.format.DateTimeFormatter;
import java.time.format.DateTimeParseException;
import java.util.LinkedHashMap;
import java.util.LinkedHashSet;
import java.util.List;
import java.util.Locale;
import java.util.Map;
import java.util.Optional;
import java.util.regex.Matcher;
import java.util.regex.Pattern;

@Service
public class ContractAnalysisServiceImpl implements ContractAnalysisService {

    private static final Logger log = LoggerFactory.getLogger(ContractAnalysisServiceImpl.class);
    public static final String VERSION = "2026.03.12-java-v1";

    private static final Pattern CONTRACT_NUMBER_PRIMARY = Pattern.compile(
            "(?iu)договор(?:а)?(?:\\s+займа)?\\s*(?:№|N|No\\.?|#)\\s*([\\p{L}\\d\\-/]{4,})");
    private static final Pattern CONTRACT_NUMBER_FALLBACK = Pattern.compile(
            "(?iu)№\\s*([\\p{L}\\d\\-/]{6,})");
    private static final Pattern DATE_PATTERN = Pattern.compile(
            "(?iu)(?:от\\s*)?(\\d{2}[./-]\\d{2}[./-]\\d{4})");
    private static final Pattern INN_PATTERN = Pattern.compile("(?iu)\\bИНН\\s*[:№]?\\s*(\\d{10}|\\d{12})\\b");
    private static final Pattern WEBSITE_CONTEXT_PATTERN = Pattern.compile(
            "(?iu)(?:сайт|на\\s+сайте|адрес\\s+сайта|официальный\\s+сайт|https?://)\\s*[:\\s]*((?:https?://)?[\\p{L}a-z0-9.-]+\\.[\\p{L}a-z]{2,})"
    );
    private static final Pattern DOMAIN_PATTERN = Pattern.compile(
            "(?iu)\\b((?:https?://)?(?:www\\.)?[\\p{L}a-z0-9.-]+\\.[\\p{L}a-z]{2,})(?:/[^\\s]*)?"
    );

    private static final Pattern CREDIT_AMOUNT_PATTERN_1 = Pattern.compile(
            "(?iu)сумма\\s+(?:предоставляемого\\s+)?(?:займа|кредита)\\s*(?:составляет)?\\s*[:\\-]?\\s*([\\d\\s.,]{1,20})");
    private static final Pattern CREDIT_AMOUNT_PATTERN_2 = Pattern.compile(
            "(?iu)сумма\\s+займа\\s*[:\\-]?\\s*([\\d\\s.,]{1,20})");

    private static final Pattern INSURANCE_AMOUNT_PATTERN_1 = Pattern.compile(
            "(?iu)страхов(?:ая|ого|ой)?\\s*(?:премия|продукт|услуг[аи])[^\\d]{0,40}([\\d\\s.,]{1,20})");
    private static final Pattern INSURANCE_AMOUNT_PATTERN_2 = Pattern.compile(
            "(?iu)стоимость\\s*(?:подключения\\s*)?к\\s*программе\\s*страхован(?:ия|ию)[^\\d]{0,40}([\\d\\s.,]{1,20})");
    private static final Pattern INSURANCE_AMOUNT_PATTERN_3 = Pattern.compile(
            "(?iu)стоимость\\s+страхован(?:ия|ию|ием)\\s*(?:составляет)?\\s*[:\\-]?\\s*([\\d\\s.,]{1,20})");
    private static final BigDecimal MIN_INSURANCE_AMOUNT = BigDecimal.valueOf(100);
    private static final BigDecimal MAX_INSURANCE_AMOUNT = BigDecimal.valueOf(100_000);
    private static final int DEDUP_PARAGRAPH_MIN_LENGTH = 140;

    private static final Pattern COMPANY_SHORT_PATTERN = Pattern.compile(
            "(?iu)\\b(ООО|АО|ПАО|САО|НАО|ЗАО|ИП|МФК|МКК)\\s*[«\"']?([\\p{L}\\d\\s\\-\\.]{2,120})");
    private static final Pattern COMPANY_FULL_PATTERN = Pattern.compile(
            "(?iu)Общество\\s+с\\s+ограниченной\\s+ответственностью\\s*[«\"']([^\"»\\n]{2,120})[»\"']?");

    private static final List<DateTimeFormatter> DATE_FORMATTERS = List.of(
            DateTimeFormatter.ofPattern("dd.MM.yyyy"),
            DateTimeFormatter.ofPattern("dd-MM-yyyy"),
            DateTimeFormatter.ofPattern("dd/MM/yyyy")
    );

    private final ObjectMapper objectMapper;
    private final CompanyResolver companyResolver;
    private final RefundStatisticsService refundStatisticsService;
    private final CoolingPeriodCalculator coolingPeriodCalculator;
    private final DocumentTypeClassifier documentTypeClassifier;
    private final ContractFieldExtractor contractFieldExtractor;
    private final ServiceDetectionEngine serviceDetectionEngine;
    private volatile TokenNameFinderModel organizationModel;
    private volatile boolean modelLoadAttempted = false;

    public ContractAnalysisServiceImpl(
            ObjectMapper objectMapper,
            CompanyResolver companyResolver,
            RefundStatisticsService refundStatisticsService,
            CoolingPeriodCalculator coolingPeriodCalculator,
            DocumentTypeClassifier documentTypeClassifier,
            ContractFieldExtractor contractFieldExtractor,
            ServiceDetectionEngine serviceDetectionEngine
    ) {
        this.objectMapper = objectMapper;
        this.companyResolver = companyResolver;
        this.refundStatisticsService = refundStatisticsService;
        this.coolingPeriodCalculator = coolingPeriodCalculator;
        this.documentTypeClassifier = documentTypeClassifier;
        this.contractFieldExtractor = contractFieldExtractor;
        this.serviceDetectionEngine = serviceDetectionEngine;
    }

    @Override
    public ContractAnalysisResult analyze(String text) {
        String normalized = normalizeText(text);
        DocumentTypeClassificationResult documentTypeResult = documentTypeClassifier.classify(normalized);
        ContractFieldExtractionResult fieldExtractionResult = contractFieldExtractor.extract(normalized);

        String contractNumber = firstNonBlank(
                fieldExtractionResult.contractNumber(),
                extractContractNumber(normalized).orElse(null)
        );
        LocalDate contractDate = firstNonNull(
                fieldExtractionResult.contractDate(),
                extractContractDate(normalized).orElse(null)
        );
        BigDecimal creditAmount = extractCreditAmount(normalized).orElse(null);
        ServiceDetectionResult serviceDetectionResult = serviceDetectionEngine.detect(normalized);
        BigDecimal insuranceAmount = extractInsuranceAmount(normalized).orElse(null);
        BigDecimal detectedServicesTotal = positiveOrNull(serviceDetectionResult.totalAmount());
        BigDecimal detectedInsuranceTotal = sumDetectedServicesByType(serviceDetectionResult, "insurance");
        BigDecimal validatedInsuranceFallback = validateInsuranceFallback(insuranceAmount, creditAmount);
        BigDecimal resolvedInsuranceAmount = firstPositive(detectedInsuranceTotal, validatedInsuranceFallback);
        BigDecimal resolvedRefundAmount = firstPositive(detectedServicesTotal, resolvedInsuranceAmount);
        String extractedInn = firstNonBlank(
                fieldExtractionResult.companyInn(),
                extractInn(normalized).orElse(null)
        );
        String extractedOgrn = fieldExtractionResult.companyOgrn();
        String extractedDomain = extractDomain(normalized).orElse(null);
        CompanyExtraction companyExtraction = buildCompanyExtraction(fieldExtractionResult, normalized);
        Optional<CompanyData> resolvedCompany = companyResolver.resolve(
                extractedDomain,
                companyExtraction.name(),
                extractedInn,
                CompanyType.MFO
        );
        String resolvedCompanyName = resolvedCompany.map(CompanyData::name).orElse(companyExtraction.name());
        String resolvedDomain = resolvedCompany.map(CompanyData::domain).orElse(extractedDomain);
        String resolutionSource = resolvedCompany.isPresent() ? "knowledge_base" : companyExtraction.source();
        CoolingPeriodResult coolingPeriod = coolingPeriodCalculator.calculate(contractDate);

        List<String> inferredTypicalServices = refundStatisticsService.inferTypicalServices(
                resolvedDomain,
                creditAmount,
                resolvedInsuranceAmount
        );
        List<String> detectedServiceNames = serviceDetectionResult.services().stream()
                .map(DetectedService::name)
                .distinct()
                .toList();
        List<String> typicalServices = mergeDistinct(detectedServiceNames, inferredTypicalServices);

        Map<String, BigDecimal> fieldConfidence = new LinkedHashMap<>();
        fieldConfidence.put("documentType", documentTypeResult.confidence());
        fieldConfidence.put("contractNumber", maxConfidence(
                score(contractNumber != null, BigDecimal.valueOf(0.90)),
                extractorConfidence(fieldExtractionResult, "contract_number")
        ));
        fieldConfidence.put("contractDate", maxConfidence(
                score(contractDate != null, BigDecimal.valueOf(0.85)),
                extractorConfidence(fieldExtractionResult, "contract_date")
        ));
        fieldConfidence.put("creditAmount", score(creditAmount != null, BigDecimal.valueOf(0.85)));
        fieldConfidence.put("insuranceAmount", score(resolvedInsuranceAmount != null, BigDecimal.valueOf(0.80)));
        fieldConfidence.put("serviceDetection", score(!serviceDetectionResult.services().isEmpty(), BigDecimal.valueOf(0.87)));
        fieldConfidence.put("refundAmount", score(resolvedRefundAmount != null, BigDecimal.valueOf(0.90)));
        fieldConfidence.put("companyName", maxConfidence(
                companyExtraction.confidence(),
                extractorConfidence(fieldExtractionResult, "company_name")
        ));
        fieldConfidence.put("companyDomain", score(resolvedDomain != null, BigDecimal.valueOf(0.90)));
        fieldConfidence.put("companyInn", maxConfidence(
                score(extractedInn != null, BigDecimal.valueOf(0.90)),
                extractorConfidence(fieldExtractionResult, "company_inn")
        ));
        fieldConfidence.put("companyOgrn", extractorConfidence(fieldExtractionResult, "company_ogrn"));
        fieldConfidence.put("borrowerName", extractorConfidence(fieldExtractionResult, "borrower_name"));
        fieldConfidence.put("passportSeries", extractorConfidence(fieldExtractionResult, "passport_series"));
        fieldConfidence.put("passportNumber", extractorConfidence(fieldExtractionResult, "passport_number"));
        fieldConfidence.put("phone", extractorConfidence(fieldExtractionResult, "phone"));
        fieldConfidence.put("email", extractorConfidence(fieldExtractionResult, "email"));
        fieldConfidence.put("companyResolved", score(resolvedCompany.isPresent(), BigDecimal.valueOf(0.92)));
        fieldConfidence.put("coolingPeriod", score(contractDate != null, BigDecimal.valueOf(0.95)));

        BigDecimal totalConfidence = average(fieldConfidence.values());
        String payload = toPayload(normalized, contractNumber, contractDate, creditAmount, resolvedInsuranceAmount,
                resolvedRefundAmount, serviceDetectionResult, documentTypeResult, fieldExtractionResult,
                companyExtraction, extractedInn, extractedOgrn, extractedDomain, resolvedCompanyName, resolvedDomain,
                resolutionSource, typicalServices, coolingPeriod, fieldConfidence, totalConfidence);

        log.info(
                "Contract analysis completed: docType={}, contractNumber={}, date={}, creditAmount={}, insuranceAmount={}, refundAmount={}, detectedServices={}, company={}, domain={}, confidence={}",
                documentTypeResult.documentType(),
                contractNumber,
                contractDate,
                creditAmount,
                resolvedInsuranceAmount,
                resolvedRefundAmount,
                serviceDetectionResult.services().size(),
                resolvedCompanyName,
                resolvedDomain,
                totalConfidence
        );

        return new ContractAnalysisResult(
                contractNumber,
                contractDate,
                creditAmount,
                resolvedInsuranceAmount,
                resolvedCompanyName,
                fieldConfidence,
                totalConfidence,
                payload
        );
    }

    private Optional<String> extractContractNumber(String text) {
        Matcher matcher = CONTRACT_NUMBER_PRIMARY.matcher(text);
        if (matcher.find()) {
            return Optional.ofNullable(cleanToken(matcher.group(1)));
        }
        matcher = CONTRACT_NUMBER_FALLBACK.matcher(text);
        if (matcher.find()) {
            return Optional.ofNullable(cleanToken(matcher.group(1)));
        }
        return Optional.empty();
    }

    private Optional<LocalDate> extractContractDate(String text) {
        Matcher matcher = DATE_PATTERN.matcher(text);
        while (matcher.find()) {
            String rawDate = matcher.group(1);
            LocalDate parsed = parseDate(rawDate);
            if (parsed != null) {
                return Optional.of(parsed);
            }
        }
        return Optional.empty();
    }

    private Optional<String> extractInn(String text) {
        Matcher matcher = INN_PATTERN.matcher(text);
        if (matcher.find()) {
            return Optional.ofNullable(cleanToken(matcher.group(1)));
        }
        return Optional.empty();
    }

    private Optional<String> extractDomain(String text) {
        Matcher contextual = WEBSITE_CONTEXT_PATTERN.matcher(text);
        while (contextual.find()) {
            String normalized = DomainNormalizer.normalize(contextual.group(1));
            if (isLikelyBusinessDomain(normalized)) {
                return Optional.of(normalized);
            }
        }

        Map<String, Long> frequencies = new LinkedHashMap<>();
        Matcher matcher = DOMAIN_PATTERN.matcher(text);
        while (matcher.find()) {
            String candidate = DomainNormalizer.normalize(matcher.group(1));
            if (!isLikelyBusinessDomain(candidate)) {
                continue;
            }
            frequencies.put(candidate, frequencies.getOrDefault(candidate, 0L) + 1L);
        }

        return frequencies.entrySet().stream()
                .sorted((a, b) -> Long.compare(b.getValue(), a.getValue()))
                .map(Map.Entry::getKey)
                .findFirst();
    }

    private Optional<BigDecimal> extractCreditAmount(String text) {
        for (Pattern pattern : List.of(CREDIT_AMOUNT_PATTERN_1, CREDIT_AMOUNT_PATTERN_2)) {
            Matcher matcher = pattern.matcher(text);
            if (matcher.find()) {
                BigDecimal amount = parseAmount(matcher.group(1));
                if (amount != null) {
                    return Optional.of(amount);
                }
            }
        }
        return Optional.empty();
    }

    private Optional<BigDecimal> extractInsuranceAmount(String text) {
        BigDecimal bestCandidate = null;
        for (Pattern pattern : List.of(
                INSURANCE_AMOUNT_PATTERN_1,
                INSURANCE_AMOUNT_PATTERN_2,
                INSURANCE_AMOUNT_PATTERN_3
        )) {
            Matcher matcher = pattern.matcher(text);
            while (matcher.find()) {
                BigDecimal amount = parseAmount(matcher.group(1));
                if (amount == null || !isPlausibleInsuranceAmount(text, matcher.start(), matcher.end(), amount)) {
                    continue;
                }
                if (bestCandidate == null || amount.compareTo(bestCandidate) < 0) {
                    bestCandidate = amount;
                }
            }
        }
        return Optional.ofNullable(bestCandidate);
    }

    private CompanyExtraction extractCompanyName(String text) {
        Matcher fullMatcher = COMPANY_FULL_PATTERN.matcher(text);
        if (fullMatcher.find()) {
            String name = "ООО \"" + cleanCompanyName(fullMatcher.group(1)) + "\"";
            return new CompanyExtraction(name, BigDecimal.valueOf(0.88), "regex_full");
        }

        Matcher shortMatcher = COMPANY_SHORT_PATTERN.matcher(text);
        if (shortMatcher.find()) {
            String prefix = shortMatcher.group(1).toUpperCase(Locale.ROOT);
            String body = cleanCompanyName(shortMatcher.group(2));
            String name = prefix + " \"" + body + "\"";
            return new CompanyExtraction(name, BigDecimal.valueOf(0.84), "regex_short");
        }

        Optional<CompanyExtraction> nlpCompany = extractCompanyByOpenNlp(text);
        return nlpCompany.orElseGet(() -> new CompanyExtraction(null, BigDecimal.ZERO, "not_found"));
    }

    private Optional<CompanyExtraction> extractCompanyByOpenNlp(String text) {
        TokenNameFinderModel model = getOrLoadOrganizationModel();
        if (model == null || text.isBlank()) {
            return Optional.empty();
        }

        String[] tokens = SimpleTokenizer.INSTANCE.tokenize(text);
        if (tokens.length == 0) {
            return Optional.empty();
        }

        NameFinderME finder = new NameFinderME(model);
        Span[] spans = finder.find(tokens);
        double[] spanProbs = finder.probs(spans);
        finder.clearAdaptiveData();

        String bestCandidate = null;
        BigDecimal bestConfidence = BigDecimal.ZERO;
        for (int i = 0; i < spans.length; i++) {
            Span span = spans[i];
            String candidate = joinTokens(tokens, span.getStart(), span.getEnd());
            if (candidate == null || candidate.isBlank()) {
                continue;
            }
            String cleaned = cleanCompanyName(candidate);
            if (cleaned.length() < 3) {
                continue;
            }
            BigDecimal confidence = BigDecimal.valueOf(Math.max(0.0, Math.min(1.0, spanProbs[i])))
                    .setScale(4, RoundingMode.HALF_UP);
            if (confidence.compareTo(bestConfidence) > 0) {
                bestCandidate = cleaned;
                bestConfidence = confidence;
            }
        }

        if (bestCandidate == null) {
            return Optional.empty();
        }
        return Optional.of(new CompanyExtraction(bestCandidate, bestConfidence, "opennlp"));
    }

    private TokenNameFinderModel getOrLoadOrganizationModel() {
        if (modelLoadAttempted) {
            return organizationModel;
        }
        synchronized (this) {
            if (modelLoadAttempted) {
                return organizationModel;
            }
            modelLoadAttempted = true;
            List<String> modelLocations = List.of(
                    "models/opennlp/ru-ner-organization.bin",
                    "models/opennlp/en-ner-organization.bin",
                    "opennlp/models/ru-ner-organization.bin",
                    "opennlp/models/en-ner-organization.bin"
            );
            for (String location : modelLocations) {
                try (InputStream in = Thread.currentThread().getContextClassLoader().getResourceAsStream(location)) {
                    if (in == null) {
                        continue;
                    }
                    organizationModel = new TokenNameFinderModel(in);
                    log.info("OpenNLP organization model loaded from {}", location);
                    return organizationModel;
                } catch (IOException e) {
                    log.warn("Failed to load OpenNLP model from {}", location, e);
                }
            }
            log.warn("OpenNLP organization model is not available on classpath, fallback to regex extraction only");
            return null;
        }
    }

    private String normalizeText(String text) {
        if (text == null || text.isBlank()) {
            return "";
        }
        String normalized = text
                .replace('\u00A0', ' ')
                .replace('\u2007', ' ')
                .replace('\u202F', ' ')
                .replaceAll("[\\t\\x0B\\f\\r]+", " ")
                .replaceAll(" +", " ")
                .replaceAll("\\n{3,}", "\n\n")
                .trim();
        return deduplicateRepeatedParagraphs(normalized);
    }

    private LocalDate parseDate(String rawDate) {
        if (rawDate == null) {
            return null;
        }
        String normalized = rawDate.replace('/', '.').replace('-', '.');
        for (DateTimeFormatter formatter : DATE_FORMATTERS) {
            try {
                return LocalDate.parse(normalized, formatter);
            } catch (DateTimeParseException ignored) {
                // Try next format.
            }
        }
        return null;
    }

    private BigDecimal parseAmount(String rawAmount) {
        if (rawAmount == null || rawAmount.isBlank()) {
            return null;
        }
        String amount = rawAmount
                .replace('\u00A0', ' ')
                .replaceAll("[^\\d,\\. ]", "")
                .replace(" ", "");
        if (amount.isBlank()) {
            return null;
        }

        if (amount.contains(",") && amount.contains(".")) {
            if (amount.lastIndexOf(',') > amount.lastIndexOf('.')) {
                amount = amount.replace(".", "").replace(',', '.');
            } else {
                amount = amount.replace(",", "");
            }
        } else if (amount.contains(",")) {
            amount = amount.replace(',', '.');
        }

        try {
            return new BigDecimal(amount).setScale(2, RoundingMode.HALF_UP);
        } catch (NumberFormatException ex) {
            log.debug("Cannot parse amount '{}'", rawAmount);
            return null;
        }
    }

    private boolean isPlausibleInsuranceAmount(String text, int start, int end, BigDecimal amount) {
        if (amount.compareTo(MIN_INSURANCE_AMOUNT) < 0 || amount.compareTo(MAX_INSURANCE_AMOUNT) > 0) {
            return false;
        }

        int contextStart = Math.max(0, start - 120);
        int contextEnd = Math.min(text.length(), end + 120);
        String context = text.substring(contextStart, contextEnd).toLowerCase(Locale.ROOT);

        if (context.contains("страховая сумма")
                || context.contains("страховых выплат")
                || context.contains("страховой выплаты")
                || context.contains("сумма займа")
                || context.contains("полная стоимость займа")) {
            return false;
        }

        return context.contains("стоимость")
                || context.contains("прем")
                || context.contains("в размере")
                || context.contains("оплата");
    }

    private String cleanToken(String token) {
        if (token == null) {
            return null;
        }
        return token
                .replaceAll("[\\s\\p{C}]+", "")
                .trim();
    }

    private String cleanCompanyName(String company) {
        if (company == null) {
            return "";
        }
        String cleaned = company
                .replaceAll("[\\n\\r\\t]+", " ")
                .replaceAll("\\s{2,}", " ")
                .replaceAll("([,;:\\(]).*$", "")
                .replaceAll("^[\"«']+|[\"»']+$", "")
                .trim();
        return cleaned.length() > 140 ? cleaned.substring(0, 140).trim() : cleaned;
    }

    private boolean isLikelyBusinessDomain(String domain) {
        if (domain == null || domain.isBlank()) {
            return false;
        }
        String normalized = domain.toLowerCase(Locale.ROOT);
        List<String> blocked = List.of(
                "gmail.com",
                "mail.ru",
                "yandex.ru",
                "yandex.com",
                "icloud.com",
                "outlook.com"
        );
        for (String noise : blocked) {
            if (normalized.equals(noise) || normalized.endsWith("." + noise)) {
                return false;
            }
        }
        return true;
    }

    private BigDecimal score(boolean present, BigDecimal confidenceIfPresent) {
        return present ? confidenceIfPresent : BigDecimal.ZERO;
    }

    private BigDecimal average(Iterable<BigDecimal> values) {
        BigDecimal sum = BigDecimal.ZERO;
        int count = 0;
        for (BigDecimal value : values) {
            sum = sum.add(value);
            count++;
        }
        if (count == 0) {
            return BigDecimal.ZERO;
        }
        return sum.divide(BigDecimal.valueOf(count), 4, RoundingMode.HALF_UP);
    }

    private CompanyExtraction buildCompanyExtraction(ContractFieldExtractionResult fieldExtractionResult, String normalizedText) {
        if (fieldExtractionResult.companyName() != null && !fieldExtractionResult.companyName().isBlank()) {
            BigDecimal confidence = extractorConfidence(fieldExtractionResult, "company_name");
            if (confidence.compareTo(BigDecimal.ZERO) <= 0) {
                confidence = BigDecimal.valueOf(0.80).setScale(4, RoundingMode.HALF_UP);
            }
            return new CompanyExtraction(fieldExtractionResult.companyName().trim(), confidence, "field_extractor");
        }
        return extractCompanyName(normalizedText);
    }

    private BigDecimal extractorConfidence(ContractFieldExtractionResult result, String key) {
        if (result == null || result.fieldConfidence() == null || key == null) {
            return BigDecimal.ZERO.setScale(4, RoundingMode.HALF_UP);
        }
        BigDecimal confidence = result.fieldConfidence().get(key);
        if (confidence == null) {
            return BigDecimal.ZERO.setScale(4, RoundingMode.HALF_UP);
        }
        return confidence.setScale(4, RoundingMode.HALF_UP);
    }

    private BigDecimal maxConfidence(BigDecimal a, BigDecimal b) {
        if (a == null && b == null) {
            return BigDecimal.ZERO.setScale(4, RoundingMode.HALF_UP);
        }
        if (a == null) {
            return b;
        }
        if (b == null) {
            return a;
        }
        return a.max(b);
    }

    private <T> T firstNonNull(T first, T second) {
        return first != null ? first : second;
    }

    private String firstNonBlank(String first, String second) {
        if (first != null && !first.isBlank()) {
            return first.trim();
        }
        if (second != null && !second.isBlank()) {
            return second.trim();
        }
        return null;
    }

    private List<String> mergeDistinct(List<String> primary, List<String> secondary) {
        Map<String, String> merged = new LinkedHashMap<>();
        if (primary != null) {
            for (String value : primary) {
                String normalized = normalizeServiceLabel(value);
                if (normalized != null) {
                    merged.putIfAbsent(normalized, value.trim());
                }
            }
        }
        if (secondary != null) {
            for (String value : secondary) {
                String normalized = normalizeServiceLabel(value);
                if (normalized != null) {
                    merged.putIfAbsent(normalized, value.trim());
                }
            }
        }
        return List.copyOf(merged.values());
    }

    private String normalizeServiceLabel(String value) {
        if (value == null || value.isBlank()) {
            return null;
        }
        return value.trim().toLowerCase(Locale.ROOT);
    }

    private BigDecimal positiveOrNull(BigDecimal value) {
        if (value == null || value.compareTo(BigDecimal.ZERO) <= 0) {
            return null;
        }
        return value;
    }

    private BigDecimal maxPositive(BigDecimal first, BigDecimal second) {
        BigDecimal firstPositive = positiveOrNull(first);
        BigDecimal secondPositive = positiveOrNull(second);
        if (firstPositive == null) {
            return secondPositive;
        }
        if (secondPositive == null) {
            return firstPositive;
        }
        return firstPositive.max(secondPositive);
    }

    private BigDecimal firstPositive(BigDecimal first, BigDecimal second) {
        BigDecimal firstPositive = positiveOrNull(first);
        if (firstPositive != null) {
            return firstPositive;
        }
        return positiveOrNull(second);
    }

    private BigDecimal validateInsuranceFallback(BigDecimal insuranceAmount, BigDecimal creditAmount) {
        BigDecimal positiveInsurance = positiveOrNull(insuranceAmount);
        if (positiveInsurance == null) {
            return null;
        }
        if (creditAmount == null || creditAmount.compareTo(BigDecimal.ZERO) <= 0) {
            return positiveInsurance;
        }

        BigDecimal maxReasonableRelativeToCredit = creditAmount.multiply(BigDecimal.valueOf(2.5d))
                .setScale(2, RoundingMode.HALF_UP);
        if (positiveInsurance.compareTo(maxReasonableRelativeToCredit) > 0) {
            log.info("Ignoring implausible insurance fallback amount {} for credit amount {}", positiveInsurance, creditAmount);
            return null;
        }
        return positiveInsurance;
    }

    private BigDecimal sumDetectedServicesByType(ServiceDetectionResult result, String type) {
        if (result == null || result.services() == null || type == null || type.isBlank()) {
            return null;
        }

        BigDecimal total = BigDecimal.ZERO;
        boolean found = false;
        for (DetectedService service : result.services()) {
            if (service == null || service.amount() == null || service.type() == null) {
                continue;
            }
            if (!type.equalsIgnoreCase(service.type())) {
                continue;
            }
            total = total.add(service.amount());
            found = true;
        }

        return found ? total.setScale(2, RoundingMode.HALF_UP) : null;
    }

    private String deduplicateRepeatedParagraphs(String text) {
        if (text == null || text.isBlank()) {
            return "";
        }

        String[] paragraphs = text.split("\\n\\n+");
        LinkedHashSet<String> longFingerprints = new LinkedHashSet<>();
        StringBuilder builder = new StringBuilder(text.length());

        for (String paragraph : paragraphs) {
            String trimmed = paragraph == null ? "" : paragraph.trim();
            if (trimmed.isBlank()) {
                continue;
            }

            String fingerprint = trimmed
                    .toLowerCase(Locale.ROOT)
                    .replace('ё', 'е')
                    .replaceAll("\\s+", " ")
                    .trim();

            if (fingerprint.length() >= DEDUP_PARAGRAPH_MIN_LENGTH && !longFingerprints.add(fingerprint)) {
                continue;
            }

            if (builder.length() > 0) {
                builder.append("\n\n");
            }
            builder.append(trimmed);
        }

        return builder.toString().trim();
    }

    private String toPayload(
            String normalizedText,
            String contractNumber,
            LocalDate contractDate,
            BigDecimal creditAmount,
            BigDecimal insuranceAmount,
            BigDecimal refundAmount,
            ServiceDetectionResult serviceDetectionResult,
            DocumentTypeClassificationResult documentTypeResult,
            ContractFieldExtractionResult fieldExtractionResult,
            CompanyExtraction companyExtraction,
            String companyInn,
            String companyOgrn,
            String extractedDomain,
            String resolvedCompanyName,
            String resolvedDomain,
            String companyResolutionSource,
            List<String> typicalServices,
            CoolingPeriodResult coolingPeriod,
            Map<String, BigDecimal> fieldConfidence,
            BigDecimal totalConfidence
    ) {
        Map<String, Object> payload = new LinkedHashMap<>();
        payload.put("version", VERSION);
        payload.put("contractNumber", contractNumber);
        payload.put("contractDate", contractDate == null ? null : contractDate.toString());
        payload.put("creditAmount", creditAmount);
        payload.put("insuranceAmount", insuranceAmount);
        payload.put("documentType", documentTypeResult.documentType());
        payload.put("documentTypeConfidence", documentTypeResult.confidence());
        payload.put("documentTypeMatchedKeywords", documentTypeResult.matchedKeywords());
        payload.put("companyName", companyExtraction.name());
        payload.put("companyInn", companyInn);
        payload.put("companyOgrn", companyOgrn);
        payload.put("companyDomain", extractedDomain);
        payload.put("companySource", companyExtraction.source());
        payload.put("resolvedCompanyName", resolvedCompanyName);
        payload.put("resolvedCompanyDomain", resolvedDomain);
        payload.put("companyResolutionSource", companyResolutionSource);
        Map<String, Object> companyPayload = new LinkedHashMap<>();
        companyPayload.put("name", resolvedCompanyName);
        companyPayload.put("inn", companyInn);
        companyPayload.put("ogrn", companyOgrn);
        companyPayload.put("domain", resolvedDomain);
        payload.put("company", companyPayload);

        Map<String, Object> borrowerPayload = new LinkedHashMap<>();
        borrowerPayload.put("name", fieldExtractionResult.borrowerName());
        borrowerPayload.put("passport_series", fieldExtractionResult.passportSeries());
        borrowerPayload.put("passport_number", fieldExtractionResult.passportNumber());
        borrowerPayload.put("phone", fieldExtractionResult.phone());
        borrowerPayload.put("email", fieldExtractionResult.email());
        payload.put("borrower", borrowerPayload);
        payload.put("contract_fields", fieldExtractionResult);
        payload.put("typicalServices", typicalServices);
        payload.put("detectedServices", serviceDetectionResult.services());
        payload.put("detectedServicesTotalAmount", positiveOrNull(serviceDetectionResult.totalAmount()));
        payload.put("serviceDetectionConfidence", serviceDetectionResult.confidence());
        payload.put("serviceDetectionContextSignals", serviceDetectionResult.contextSignals());
        payload.put("refund_amount", refundAmount);
        payload.put("cooling_period_days_left", coolingPeriod.daysLeft());
        payload.put("cooling_period_valid", coolingPeriod.valid());
        payload.put("fieldConfidence", fieldConfidence);
        payload.put("totalConfidence", totalConfidence);
        payload.put("normalizedTextLength", normalizedText.length());

        try {
            return objectMapper.writeValueAsString(payload);
        } catch (JsonProcessingException e) {
            log.warn("Failed to serialize analysis payload", e);
            return "{}";
        }
    }

    private String joinTokens(String[] tokens, int start, int end) {
        if (start < 0 || end > tokens.length || start >= end) {
            return null;
        }
        StringBuilder sb = new StringBuilder();
        for (int i = start; i < end; i++) {
            if (i > start) {
                sb.append(' ');
            }
            sb.append(tokens[i]);
        }
        return sb.toString();
    }

    private record CompanyExtraction(String name, BigDecimal confidence, String source) {
    }
}
