package com.helpzaim.refund.contractanalysis.rules;

import com.helpzaim.refund.contractanalysis.model.structured.BorrowerData;
import com.helpzaim.refund.contractanalysis.model.structured.ServiceItem;
import opennlp.tools.namefind.NameFinderME;
import opennlp.tools.namefind.TokenNameFinderModel;
import opennlp.tools.tokenize.SimpleTokenizer;
import opennlp.tools.util.Span;
import org.slf4j.Logger;
import org.slf4j.LoggerFactory;
import org.springframework.stereotype.Component;

import java.io.IOException;
import java.io.InputStream;
import java.math.BigDecimal;
import java.math.RoundingMode;
import java.time.LocalDate;
import java.time.format.DateTimeFormatter;
import java.time.format.DateTimeParseException;
import java.util.ArrayList;
import java.util.LinkedHashMap;
import java.util.LinkedHashSet;
import java.util.List;
import java.util.Locale;
import java.util.Map;
import java.util.Optional;
import java.util.regex.Matcher;
import java.util.regex.Pattern;

@Component
public class ContractRuleEngine {

    private static final Logger log = LoggerFactory.getLogger(ContractRuleEngine.class);

    private static final Pattern CONTRACT_NUMBER_PATTERN = Pattern.compile(
            "(?iu)договор(?:а)?(?:\\s+займа)?\\s*(?:№|N|No\\.?|#)\\s*([\\p{L}\\d\\-/]{5,})"
    );
    private static final Pattern CONTRACT_DATE_PATTERN = Pattern.compile("(?iu)(?:от\\s*)?(\\d{2}[./-]\\d{2}[./-]\\d{4})");
    private static final Pattern COMPANY_PATTERN = Pattern.compile(
            "(?iu)\\b(ООО|АО|ПАО|САО|НАО|ЗАО|МФК|МКК)\\s*[«\"']?([^\"»\\n]{2,150})"
    );
    private static final Pattern FULL_COMPANY_PATTERN = Pattern.compile(
            "(?iu)обществ[ао]\\s+с\\s+ограниченной\\s+ответственностью\\s+[^\\n]{2,160}"
    );
    private static final Pattern INN_PATTERN = Pattern.compile("(?iu)\\bИНН\\s*[:№]?\\s*(\\d{10}|\\d{12})\\b");
    private static final Pattern EMAIL_PATTERN = Pattern.compile("(?iu)[\\w.%+-]+@[\\w.-]+\\.[A-Za-zА-Яа-я]{2,}");
    private static final Pattern PHONE_PATTERN = Pattern.compile("(?iu)(?:\\+7|7|8)[\\s\\-(]*\\d{3}[\\s\\)-]*\\d{3}[\\s-]*\\d{2}[\\s-]*\\d{2}");
    private static final Pattern RAW_PHONE_PATTERN = Pattern.compile("(?iu)\\b9\\d{9}\\b");
    private static final Pattern PASSPORT_PATTERN = Pattern.compile(
            "(?iu)(?:паспорт|документ[^\\n]{0,40}удостоверяющий\\s+личность)[^\\d]{0,40}(\\d{4})\\s*(\\d{6})"
    );
    private static final Pattern BORROWER_NAME_PATTERN = Pattern.compile(
            "(?iu)(?:гражданин\\s+россии|заемщик|фио)[:\\s]+([А-ЯЁ][а-яё\\-]+\\s+[А-ЯЁ][а-яё\\-]+\\s+[А-ЯЁ][а-яё\\-]+)"
    );
    private static final Pattern AMOUNT_CONTEXT_PATTERN = Pattern.compile(
            "(?iu)(?:стоимост[ьи]|сумм[аы]|преми[яи]|оплат[аы]|размер(?:е|ом)?|составляет)[^\\d]{0,40}(\\d{1,3}(?:[\\s\\u00A0]\\d{3})*(?:[.,]\\d{1,2})?|\\d{1,7}(?:[.,]\\d{1,2})?)"
    );
    private static final Pattern AMOUNT_RUB_PATTERN = Pattern.compile(
            "(?iu)(\\d{1,3}(?:[\\s\\u00A0]\\d{3})*(?:[.,]\\d{1,2})?|\\d{1,7}(?:[.,]\\d{1,2})?)\\s*(?:руб\\.?|рублей|р\\b)"
    );
    private static final Pattern ADDRESS_PATTERN = Pattern.compile(
            "(?iu)(?:адрес(?:\\s+регистрации|\\s+проживания|\\s+места\\s+пребывания)?|зарегистрирован\\s+по\\s+адресу)[:\\s]+(.{10,250})"
    );

    private static final List<DateTimeFormatter> DATE_FORMATTERS = List.of(
            DateTimeFormatter.ofPattern("dd.MM.yyyy"),
            DateTimeFormatter.ofPattern("dd-MM-yyyy"),
            DateTimeFormatter.ofPattern("dd/MM/yyyy")
    );

    private static final List<String> INSURER_MARKERS = List.of("страховщик", "вск", "д2 страхование", "страхование");
    private static final List<String> AGENT_MARKERS = List.of("альфа партнер", "агент", "субагент", "принципал");
    private static final List<String> SERVICE_MARKERS = List.of(
            "страхование",
            "телемедицина",
            "медицин",
            "юридическ",
            "консультацион",
            "рекуррент",
            "дополнительн"
    );
    private static final List<String> AMOUNT_SIGNAL_MARKERS = List.of(
            "стоимост",
            "сумм",
            "преми",
            "руб",
            "оплат",
            "составляет",
            "размер"
    );
    private static final List<String> CORPORATE_EMAIL_MARKERS = List.of(
            "info@", "support@", "noreply@", "no-reply@", "web-zaim", "alfap", "vsk", "insurance"
    );
    private static final List<String> PERSONAL_EMAIL_MARKERS = List.of(
            "gmail.com", "yandex.ru", "mail.ru", "bk.ru", "icloud.com"
    );
    private static final List<String> ADDRESS_NOISE_MARKERS = List.of(
            "места нахождения", "огрн", "инн", "р/с", "бик"
    );
    private static final BigDecimal MIN_REASONABLE_AMOUNT = BigDecimal.valueOf(100);
    private static final BigDecimal MAX_REASONABLE_AMOUNT = BigDecimal.valueOf(300_000);

    private volatile TokenNameFinderModel organizationModel;
    private volatile boolean modelLoadAttempted;

    public RuleEngineResult extract(String text) {
        String normalized = normalize(text);
        String contractNumber = firstGroup(normalized, CONTRACT_NUMBER_PATTERN, 1);
        LocalDate contractDate = extractContractDate(normalized);

        CompanyLine lender = extractLender(normalized);
        String insurerName = extractInsurerName(normalized);
        String agentName = extractAgentName(normalized);
        BorrowerData borrowerData = extractBorrower(normalized);
        List<ServiceItem> services = extractServiceItems(normalized);
        BigDecimal totalCharged = calculateTotal(services, normalized);
        List<String> nlpOrganizations = extractOrganizationsWithNlp(normalized);

        Map<String, BigDecimal> fieldConfidence = new LinkedHashMap<>();
        fieldConfidence.put("contractNumber", score(contractNumber != null, 0.9));
        fieldConfidence.put("contractDate", score(contractDate != null, 0.85));
        fieldConfidence.put("lenderName", score(lender.name() != null, 0.85));
        fieldConfidence.put("lenderInn", score(lender.inn() != null, 0.92));
        fieldConfidence.put("services", score(!services.isEmpty(), 0.8));
        fieldConfidence.put("insurer", score(insurerName != null, 0.75));
        fieldConfidence.put("agent", score(agentName != null, 0.75));
        fieldConfidence.put("borrower", score(borrowerData.fullName() != null, 0.8));
        fieldConfidence.put("amount", score(totalCharged != null, 0.8));

        return new RuleEngineResult(
                contractNumber,
                contractDate,
                lender.name(),
                lender.inn(),
                lender.address(),
                insurerName,
                agentName,
                borrowerData,
                services,
                totalCharged,
                fieldConfidence,
                nlpOrganizations
        );
    }

    private CompanyLine extractLender(String text) {
        Matcher companyMatcher = COMPANY_PATTERN.matcher(text);
        String name = null;
        if (companyMatcher.find()) {
            name = cleanCompany(companyMatcher.group(1) + " " + companyMatcher.group(2));
        } else {
            String full = firstGroup(text, FULL_COMPANY_PATTERN, 0);
            name = normalizeFullCompanyName(full);
        }
        String inn = firstGroup(text, INN_PATTERN, 1);
        String address = firstGroup(text, ADDRESS_PATTERN, 1);
        return new CompanyLine(name, inn, cleanAddress(address));
    }

    private BorrowerData extractBorrower(String text) {
        String fullName = cleanPerson(firstGroup(text, BORROWER_NAME_PATTERN, 1));
        String email = chooseBorrowerEmail(text);
        String phone = chooseBorrowerPhone(text);

        Matcher passportMatcher = PASSPORT_PATTERN.matcher(text);
        String passport = null;
        if (passportMatcher.find()) {
            passport = passportMatcher.group(1) + " " + passportMatcher.group(2);
        }

        String address = extractBorrowerAddress(text);
        return new BorrowerData(fullName, passport, address, email, phone);
    }

    private List<ServiceItem> extractServiceItems(String text) {
        List<ServiceItem> result = new ArrayList<>();
        String[] lines = text.split("\\n");
        for (String line : lines) {
            String normalizedLine = line.trim().toLowerCase(Locale.ROOT);
            if (normalizedLine.isBlank()) {
                continue;
            }

            String marker = SERVICE_MARKERS.stream()
                    .filter(normalizedLine::contains)
                    .findFirst()
                    .orElse(null);
            if (marker == null) {
                continue;
            }

            BigDecimal amount = extractAmountFromServiceLine(line);
            boolean hasPriceSignal = normalizedLine.contains("стоимост")
                    || normalizedLine.contains("руб")
                    || normalizedLine.contains("преми");
            if (!hasPriceSignal && amount == null) {
                continue;
            }
            String serviceType = detectServiceType(normalizedLine);
            String serviceName = cut(line, 150);
            String provider = detectProviderFromLine(line);
            result.add(new ServiceItem(serviceType, serviceName, provider, amount, "RUB"));
        }

        // Deduplicate by serviceName+amount.
        LinkedHashSet<String> dedup = new LinkedHashSet<>();
        List<ServiceItem> unique = new ArrayList<>();
        for (ServiceItem item : result) {
            String key = (item.serviceName() + "|" + item.amount()).toLowerCase(Locale.ROOT);
            if (dedup.add(key)) {
                unique.add(item);
            }
        }
        return unique;
    }

    private BigDecimal calculateTotal(List<ServiceItem> services, String text) {
        BigDecimal sum = BigDecimal.ZERO;
        for (ServiceItem service : services) {
            if (service.amount() != null && service.amount().compareTo(BigDecimal.ZERO) > 0) {
                sum = sum.add(service.amount());
            }
        }
        if (sum.compareTo(BigDecimal.ZERO) > 0) {
            return sum.setScale(2, RoundingMode.HALF_UP);
        }
        return extractAmount(text);
    }

    private String detectServiceType(String line) {
        if (line.contains("страх")) {
            return "insurance";
        }
        if (line.contains("медицин") || line.contains("телемед")) {
            return "medical";
        }
        if (line.contains("юрид")) {
            return "legal";
        }
        if (line.contains("рекуррент")) {
            return "recurring";
        }
        return "extra";
    }

    private String detectProviderFromLine(String line) {
        Matcher matcher = COMPANY_PATTERN.matcher(line);
        if (matcher.find()) {
            return cleanCompany(matcher.group(1) + " " + matcher.group(2));
        }
        return null;
    }

    private String extractInsurerName(String text) {
        if (text == null || text.isBlank()) {
            return null;
        }
        String lower = text.toLowerCase(Locale.ROOT);
        if (lower.contains("сао «вск»") || lower.contains("сао \"вск\"") || lower.contains("сао вск")) {
            return "САО «ВСК»";
        }
        if (lower.contains("д2 страхование")) {
            return "АО «Д2 Страхование»";
        }
        return extractByMarkers(text, INSURER_MARKERS);
    }

    private String extractAgentName(String text) {
        if (text == null || text.isBlank()) {
            return null;
        }
        String lower = text.toLowerCase(Locale.ROOT);
        if (lower.contains("альфа партнер")) {
            return "ООО «Альфа Партнер»";
        }
        if (lower.contains("еюс")) {
            return "ООО «ЕЮС»";
        }
        if (lower.contains("цифромарс")) {
            return "ООО «Цифромарс»";
        }
        return extractByMarkers(text, AGENT_MARKERS);
    }

    private String extractByMarkers(String text, List<String> markers) {
        String[] lines = text.split("\\n");
        for (String line : lines) {
            String normalizedLine = line.toLowerCase(Locale.ROOT);
            for (String marker : markers) {
                if (normalizedLine.contains(marker)) {
                    Matcher matcher = COMPANY_PATTERN.matcher(line);
                    if (matcher.find()) {
                        return cleanCompany(matcher.group(1) + " " + matcher.group(2));
                    }
                }
            }
        }
        return null;
    }

    private LocalDate extractContractDate(String text) {
        Matcher matcher = CONTRACT_DATE_PATTERN.matcher(text);
        while (matcher.find()) {
            String raw = matcher.group(1);
            LocalDate parsed = parseDate(raw);
            if (parsed != null) {
                return parsed;
            }
        }
        return null;
    }

    private LocalDate parseDate(String raw) {
        if (raw == null) {
            return null;
        }
        String normalized = raw.replace('/', '.').replace('-', '.');
        for (DateTimeFormatter formatter : DATE_FORMATTERS) {
            try {
                return LocalDate.parse(normalized, formatter);
            } catch (DateTimeParseException ignored) {
                // try next
            }
        }
        return null;
    }

    private BigDecimal extractAmount(String text) {
        if (text == null || text.isBlank()) {
            return null;
        }
        List<BigDecimal> withSignals = extractAmountsWithSignals(text);
        if (withSignals.isEmpty()) {
            return null;
        }
        return withSignals.stream().max(BigDecimal::compareTo).orElse(null);
    }

    private BigDecimal extractAmountFromServiceLine(String line) {
        if (line == null || line.isBlank()) {
            return null;
        }

        String normalized = line.toLowerCase(Locale.ROOT);
        List<BigDecimal> candidates = extractAmountsWithSignals(line);
        if (!candidates.isEmpty()) {
            return candidates.stream().max(BigDecimal::compareTo).orElse(null);
        }

        // Strict fallback for lines that clearly describe paid services.
        if (!containsAnyMarker(normalized, AMOUNT_SIGNAL_MARKERS)) {
            return null;
        }
        return extractAmount(line);
    }

    private List<BigDecimal> extractAmountsWithSignals(String text) {
        List<BigDecimal> amounts = new ArrayList<>();
        collectAmounts(AMOUNT_CONTEXT_PATTERN, text, amounts);
        collectAmounts(AMOUNT_RUB_PATTERN, text, amounts);
        return amounts;
    }

    private void collectAmounts(Pattern pattern, String text, List<BigDecimal> target) {
        Matcher matcher = pattern.matcher(text);
        while (matcher.find()) {
            BigDecimal amount = parseAmount(matcher.group(1));
            if (amount != null) {
                target.add(amount);
            }
        }
    }

    private BigDecimal parseAmount(String value) {
        if (value == null || value.isBlank()) {
            return null;
        }
        String normalized = value
                .replace('\u00A0', ' ')
                .replaceAll("[^\\d,\\. ]", "")
                .replace(" ", "");
        if (normalized.isBlank()) {
            return null;
        }
        if (normalized.contains(",") && normalized.contains(".")) {
            if (normalized.lastIndexOf(',') > normalized.lastIndexOf('.')) {
                normalized = normalized.replace(".", "").replace(',', '.');
            } else {
                normalized = normalized.replace(",", "");
            }
        } else if (normalized.contains(",")) {
            normalized = normalized.replace(',', '.');
        }
        try {
            if (normalized.matches("\\d{9,}")) {
                return null;
            }
            BigDecimal amount = new BigDecimal(normalized).setScale(2, RoundingMode.HALF_UP);
            // Exclude IDs and unrealistic sums for refund context.
            if (amount.compareTo(MIN_REASONABLE_AMOUNT) < 0) {
                return null;
            }
            if (amount.compareTo(MAX_REASONABLE_AMOUNT) > 0) {
                return null;
            }
            return amount;
        } catch (NumberFormatException e) {
            return null;
        }
    }

    private List<String> extractOrganizationsWithNlp(String text) {
        TokenNameFinderModel model = getOrLoadOrganizationModel();
        if (model == null || text.isBlank()) {
            return List.of();
        }

        String[] tokens = SimpleTokenizer.INSTANCE.tokenize(text);
        if (tokens.length == 0) {
            return List.of();
        }

        NameFinderME finder = new NameFinderME(model);
        Span[] spans = finder.find(tokens);
        finder.clearAdaptiveData();

        LinkedHashSet<String> names = new LinkedHashSet<>();
        for (Span span : spans) {
            String candidate = joinTokens(tokens, span.getStart(), span.getEnd());
            String cleaned = cleanCompany(candidate);
            if (cleaned != null && cleaned.length() >= 3) {
                names.add(cleaned);
            }
        }
        return new ArrayList<>(names);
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
                    "models/opennlp/en-ner-organization.bin"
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
                    log.warn("Failed to load OpenNLP model {}", location, e);
                }
            }
            log.warn("OpenNLP organization model not found, NLP part disabled for rule engine");
            return null;
        }
    }

    private String joinTokens(String[] tokens, int start, int end) {
        if (start < 0 || end > tokens.length || start >= end) {
            return null;
        }
        StringBuilder builder = new StringBuilder();
        for (int i = start; i < end; i++) {
            if (i > start) {
                builder.append(' ');
            }
            builder.append(tokens[i]);
        }
        return builder.toString();
    }

    private String normalize(String text) {
        if (text == null || text.isBlank()) {
            return "";
        }
        return text
                .replace('\u00A0', ' ')
                .replace('\u2007', ' ')
                .replace('\u202F', ' ')
                .replaceAll("[\\t\\x0B\\f\\r]+", " ")
                .replaceAll(" +", " ")
                .replaceAll("\\n{3,}", "\n\n")
                .trim();
    }

    private String firstGroup(String text, Pattern pattern, int group) {
        if (text == null || text.isBlank()) {
            return null;
        }
        Matcher matcher = pattern.matcher(text);
        if (matcher.find()) {
            return matcher.group(group);
        }
        return null;
    }

    private String cleanCompany(String value) {
        if (value == null || value.isBlank()) {
            return null;
        }
        return value
                .replaceAll("[\\n\\r\\t]+", " ")
                .replaceAll("\\s{2,}", " ")
                .replaceAll("^[\"«']+|[\"»']+$", "")
                .replaceAll("([,;:\\(]).*$", "")
                .trim();
    }

    private String normalizeFullCompanyName(String value) {
        if (value == null || value.isBlank()) {
            return null;
        }
        String cleaned = value.replaceAll("[\\n\\r\\t]+", " ")
                .replaceAll("\\s{2,}", " ")
                .trim();
        if (cleaned.toLowerCase(Locale.ROOT).startsWith("общество с ограниченной ответственностью")) {
            cleaned = "ООО " + cleaned.substring("общество с ограниченной ответственностью".length()).trim();
        }
        return cleanCompany(cleaned);
    }

    private String cleanPerson(String value) {
        if (value == null || value.isBlank()) {
            return null;
        }
        return value.replaceAll("\\s{2,}", " ").trim();
    }

    private String cleanAddress(String value) {
        if (value == null || value.isBlank()) {
            return null;
        }
        String cleaned = value.replaceAll("\\s{2,}", " ").trim();
        return cleaned.length() > 260 ? cleaned.substring(0, 260).trim() : cleaned;
    }

    private String cut(String value, int max) {
        if (value == null) {
            return null;
        }
        String cleaned = value.replaceAll("\\s+", " ").trim();
        return cleaned.length() <= max ? cleaned : cleaned.substring(0, max).trim();
    }

    private String extractBorrowerAddress(String text) {
        if (text == null || text.isBlank()) {
            return null;
        }
        Matcher matcher = ADDRESS_PATTERN.matcher(text);
        while (matcher.find()) {
            String address = cleanAddress(matcher.group(1));
            if (address == null) {
                continue;
            }
            String lower = address.toLowerCase(Locale.ROOT);
            if (containsAnyMarker(lower, ADDRESS_NOISE_MARKERS)) {
                continue;
            }
            if (lower.contains("область") || lower.contains("край") || lower.contains("республика")
                    || lower.contains("ул.") || lower.contains("дом")) {
                return address;
            }
        }
        return cleanAddress(firstGroup(text, ADDRESS_PATTERN, 1));
    }

    private String chooseBorrowerEmail(String text) {
        if (text == null || text.isBlank()) {
            return null;
        }
        Matcher matcher = EMAIL_PATTERN.matcher(text);
        String best = null;
        int bestScore = Integer.MIN_VALUE;
        while (matcher.find()) {
            String candidate = matcher.group(0);
            if (candidate == null) {
                continue;
            }
            String lower = candidate.toLowerCase(Locale.ROOT);
            int score = 0;
            if (containsAnyMarker(lower, PERSONAL_EMAIL_MARKERS)) {
                score += 4;
            }
            if (containsAnyMarker(lower, CORPORATE_EMAIL_MARKERS)) {
                score -= 3;
            }
            if (lower.contains("@")) {
                score += 1;
            }
            if (score > bestScore) {
                best = candidate;
                bestScore = score;
            }
        }
        return best;
    }

    private String chooseBorrowerPhone(String text) {
        if (text == null || text.isBlank()) {
            return null;
        }
        List<String> candidates = new ArrayList<>();
        Matcher strictMatcher = PHONE_PATTERN.matcher(text);
        while (strictMatcher.find()) {
            String phone = strictMatcher.group(0).replaceAll("[^\\d]", "");
            if (!phone.isBlank()) {
                candidates.add(phone);
            }
        }
        Matcher rawMatcher = RAW_PHONE_PATTERN.matcher(text);
        while (rawMatcher.find()) {
            candidates.add(rawMatcher.group(0));
        }
        String best = null;
        int bestScore = Integer.MIN_VALUE;
        for (String candidate : candidates) {
            String digits = candidate.replaceAll("\\D", "");
            if (digits.length() < 10 || digits.length() > 11) {
                continue;
            }
            int score = 0;
            if (digits.length() == 10 && digits.startsWith("9")) {
                score += 4;
            }
            if (digits.length() == 11 && (digits.startsWith("79") || digits.startsWith("89"))) {
                score += 3;
            }
            if (digits.startsWith("7800")) {
                score -= 3;
            }
            if (score > bestScore) {
                bestScore = score;
                best = digits;
            }
        }
        return best;
    }

    private boolean containsAnyMarker(String text, List<String> markers) {
        for (String marker : markers) {
            if (text.contains(marker)) {
                return true;
            }
        }
        return false;
    }

    private BigDecimal score(boolean present, double confidence) {
        return present
                ? BigDecimal.valueOf(confidence).setScale(4, RoundingMode.HALF_UP)
                : BigDecimal.ZERO.setScale(4, RoundingMode.HALF_UP);
    }

    private record CompanyLine(String name, String inn, String address) {
    }

    public record RuleEngineResult(
            String contractNumber,
            LocalDate contractDate,
            String lenderName,
            String lenderInn,
            String lenderAddress,
            String insurerName,
            String agentName,
            BorrowerData borrowerData,
            List<ServiceItem> services,
            BigDecimal totalChargedAmount,
            Map<String, BigDecimal> confidenceByField,
            List<String> nlpOrganizations
    ) {
        public Optional<String> bestInsurerName() {
            return Optional.ofNullable(insurerName);
        }

        public Optional<String> bestAgentName() {
            return Optional.ofNullable(agentName);
        }
    }
}
