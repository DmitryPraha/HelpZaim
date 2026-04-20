package com.helpzaim.refund.contractanalysis.service.impl;

import com.helpzaim.refund.contractanalysis.model.ContractFieldExtractionResult;
import com.helpzaim.refund.contractanalysis.service.ContractFieldExtractor;
import org.slf4j.Logger;
import org.slf4j.LoggerFactory;
import org.springframework.stereotype.Service;

import java.math.BigDecimal;
import java.math.RoundingMode;
import java.time.LocalDate;
import java.time.format.DateTimeFormatter;
import java.time.format.DateTimeParseException;
import java.util.ArrayList;
import java.util.Comparator;
import java.util.LinkedHashMap;
import java.util.List;
import java.util.Locale;
import java.util.Map;
import java.util.Optional;
import java.util.regex.Matcher;
import java.util.regex.Pattern;

@Service
public class ContractFieldExtractorImpl implements ContractFieldExtractor {

    private static final Logger log = LoggerFactory.getLogger(ContractFieldExtractorImpl.class);

    private static final List<DateTimeFormatter> DATE_FORMATTERS = List.of(
            DateTimeFormatter.ofPattern("dd.MM.yyyy"),
            DateTimeFormatter.ofPattern("dd-MM-yyyy"),
            DateTimeFormatter.ofPattern("dd/MM/yyyy")
    );

    private static final Pattern CONTRACT_NUMBER_PATTERN_1 = Pattern.compile(
            "(?iu)(?:договор(?:а)?(?:\\s+(?:потребительского\\s+)?(?:займа|кредита))?|кредитный\\s+договор)\\s*(?:№|N|No\\.?|#)\\s*([\\p{L}\\d\\-/]{4,})"
    );
    private static final Pattern CONTRACT_NUMBER_PATTERN_2 = Pattern.compile(
            "(?iu)номер\\s+договора\\s*[:№]?\\s*([\\p{L}\\d\\-/]{4,})"
    );
    private static final Pattern CONTRACT_NUMBER_PATTERN_3 = Pattern.compile(
            "(?iu)(?:договор[^\\n]{0,60}?)№\\s*([\\p{L}\\d\\-/]{6,})"
    );

    private static final Pattern CONTRACT_DATE_PATTERN_1 = Pattern.compile(
            "(?iu)(?:дата\\s+договора|договор[^\\n]{0,50}?от)\\s*[:\\-]?\\s*(\\d{2}[./-]\\d{2}[./-]\\d{4})"
    );
    private static final Pattern CONTRACT_DATE_PATTERN_2 = Pattern.compile(
            "(?iu)\\bот\\s*(\\d{2}[./-]\\d{2}[./-]\\d{4})"
    );
    private static final Pattern CONTRACT_DATE_PATTERN_3 = Pattern.compile(
            "(?iu)№\\s*[\\p{L}\\d\\-/]*\\d{5,}[\\p{L}\\d\\-/]*\\s*от\\s*(\\d{2}[./-]\\d{2}[./-]\\d{4})"
    );

    private static final Pattern COMPANY_FULL_PATTERN = Pattern.compile(
            "(?iu)обществ[ао]\\s+с\\s+ограниченной\\s+ответственностью\\s+[^\\n]{2,180}"
    );
    private static final Pattern COMPANY_SHORT_PATTERN = Pattern.compile(
            "(?iu)\\b(ООО|АО|ПАО|САО|НАО|ЗАО|МКК|МФК)\\s*[«\"']?([\\p{L}\\d][\\p{L}\\d\\s\\-\\.]{1,150})"
    );
    private static final Pattern COMPANY_HEADER_PATTERN = Pattern.compile(
            "(?iu)(?:^|\\n)\\s*(кому|в)\\s*[:\\-]?\\s*(ООО|АО|ПАО|САО|НАО|ЗАО|МКК|МФК)\\s*[«\"']?([\\p{L}\\d][\\p{L}\\d\\s\\-\\.]{1,150})"
    );

    private static final Pattern INN_PATTERN_1 = Pattern.compile("(?iu)\\bИНН\\s*[:№]?\\s*(\\d{10}|\\d{12})\\b");
    private static final Pattern INN_PATTERN_2 = Pattern.compile("(?iu)\\binn\\s*[:#]?\\s*(\\d{10}|\\d{12})\\b");
    private static final Pattern INN_PATTERN_3 = Pattern.compile("(?iu)инн[^\\d]{0,12}(\\d{10,12})");

    private static final Pattern OGRN_PATTERN_1 = Pattern.compile("(?iu)\\bОГРН\\s*[:№]?\\s*(\\d{13}|\\d{15})\\b");
    private static final Pattern OGRN_PATTERN_2 = Pattern.compile("(?iu)\\bogrn\\s*[:#]?\\s*(\\d{13}|\\d{15})\\b");
    private static final Pattern OGRN_PATTERN_3 = Pattern.compile("(?iu)огрн[^\\d]{0,12}(\\d{13,15})");

    private static final Pattern BORROWER_NAME_PATTERN_1 = Pattern.compile(
            "(?iu)(?:гражданин(?:ка)?\\s+россии|заемщик|заявитель|клиент|фио)\\s*[:\\-]?\\s*([А-ЯЁ][а-яё\\-]+\\s+[А-ЯЁ][а-яё\\-]+\\s+[А-ЯЁ][а-яё\\-]+)"
    );
    private static final Pattern BORROWER_NAME_PATTERN_2 = Pattern.compile(
            "(?iu)я,\\s*([А-ЯЁ][а-яё\\-]+\\s+[А-ЯЁ][а-яё\\-]+\\s+[А-ЯЁ][а-яё\\-]+)"
    );
    private static final Pattern BORROWER_NAME_PATTERN_3 = Pattern.compile(
            "(?iu)(?:^|\\n)\\s*(?:от|заявитель)\\s*[:\\-]?\\s*([А-ЯЁ][а-яё\\-]+\\s+[А-ЯЁ][а-яё\\-]+\\s+[А-ЯЁ][а-яё\\-]+)"
    );

    private static final Pattern PASSPORT_PATTERN_1 = Pattern.compile(
            "(?iu)(?:паспорт|документ[^\\n]{0,40}удостоверяющ(?:ий|его)\\s+личность)[^\\d]{0,40}(?:серия\\s*[:№]?\\s*(\\d{4}))?[^\\d]{0,30}(?:номер\\s*[:№]?\\s*(\\d{6})|(\\d{4})\\s*(\\d{6}))"
    );
    private static final Pattern PASSPORT_PATTERN_2 = Pattern.compile(
            "(?iu)серия\\s*[:№]?\\s*(\\d{4})\\s*номер\\s*[:№]?\\s*(\\d{6})"
    );
    private static final Pattern PASSPORT_PATTERN_3 = Pattern.compile("(?iu)(?<!\\d)(\\d{4})\\s*(\\d{6})(?!\\d)");

    private static final Pattern PHONE_PATTERN_1 = Pattern.compile(
            "(?iu)(?:телефон|мобильного\\s+телефона|контактный\\s+телефон|основного\\s+мобильного\\s+телефона)\\s*[:\\-]?\\s*(\\+?\\d[\\d\\-()\\s]{9,24})"
    );
    private static final Pattern PHONE_PATTERN_2 = Pattern.compile("(?iu)\\b9\\d{9}\\b");
    private static final Pattern PHONE_PATTERN_3 = Pattern.compile("(?iu)(?:\\+7|7|8)[\\s\\-()]*\\d{3}[\\s\\-()]*\\d{3}[\\s\\-()]*\\d{2}[\\s\\-()]*\\d{2}");

    private static final Pattern EMAIL_PATTERN = Pattern.compile("(?iu)[A-Za-z0-9._%+-]+@[A-Za-z0-9.-]+\\.[A-Za-zА-Яа-я]{2,}");

    private static final List<String> CONTRACT_NUMBER_CONTEXT = List.of("договор", "номер договора", "№");
    private static final List<String> CONTRACT_DATE_CONTEXT = List.of("дата договора", "договор", "индивидуальные условия", "№");
    private static final List<String> COMPANY_CONTEXT = List.of("займодавец", "кредитор", "микрокредитная", "мфо", "мкк", "мфк");
    private static final List<String> INN_CONTEXT = List.of("инн");
    private static final List<String> OGRN_CONTEXT = List.of("огрн");
    private static final List<String> BORROWER_CONTEXT = List.of("заемщик", "заявитель", "клиент", "гражданин");
    private static final List<String> PASSPORT_CONTEXT = List.of("паспорт", "удостоверяющий личность", "серия", "номер");
    private static final List<String> PHONE_CONTEXT = List.of("телефон", "контакт", "мобиль");
    private static final List<String> EMAIL_CONTEXT = List.of("email", "e-mail", "электронной почты", "почт");
    private static final Pattern LAW_REFERENCE_CONTEXT_PATTERN = Pattern.compile(
            "(?iu)(федеральн|\\bфз\\b|\\b\\d{2,3}\\s*-?\\s*фз\\b|\\bгк\\s*рф\\b|\\bук\\s*рф\\b|\\bнк\\s*рф\\b|\\bст\\.?\\s*\\d+)"
    );

    @Override
    public ContractFieldExtractionResult extract(String text) {
        String normalized = normalize(text);
        if (normalized.isBlank()) {
            return new ContractFieldExtractionResult(
                    null, null, null, null, null,
                    null, null, null, null, null, Map.of()
            );
        }

        StringCandidate contractNumberCandidate = bestStringCandidate(extractContractNumberCandidates(normalized));
        DateCandidate contractDateCandidate = bestDateCandidate(extractContractDateCandidates(normalized));
        StringCandidate companyNameCandidate = bestStringCandidate(extractCompanyNameCandidates(normalized));
        StringCandidate companyInnCandidate = bestStringCandidate(extractInnCandidates(normalized));
        StringCandidate companyOgrnCandidate = bestStringCandidate(extractOgrnCandidates(normalized));
        StringCandidate borrowerNameCandidate = bestStringCandidate(extractBorrowerNameCandidates(normalized));
        PassportCandidate passportCandidate = bestPassportCandidate(extractPassportCandidates(normalized));
        StringCandidate phoneCandidate = bestStringCandidate(extractPhoneCandidates(normalized));
        StringCandidate emailCandidate = bestStringCandidate(extractEmailCandidates(normalized));

        Map<String, BigDecimal> confidence = new LinkedHashMap<>();
        confidence.put("contract_number", confidenceOf(contractNumberCandidate));
        confidence.put("contract_date", confidenceOf(contractDateCandidate));
        confidence.put("company_name", confidenceOf(companyNameCandidate));
        confidence.put("company_inn", confidenceOf(companyInnCandidate));
        confidence.put("company_ogrn", confidenceOf(companyOgrnCandidate));
        confidence.put("borrower_name", confidenceOf(borrowerNameCandidate));
        confidence.put("passport_series", confidenceOf(passportCandidate));
        confidence.put("passport_number", confidenceOf(passportCandidate));
        confidence.put("phone", confidenceOf(phoneCandidate));
        confidence.put("email", confidenceOf(emailCandidate));

        return new ContractFieldExtractionResult(
                valueOf(contractNumberCandidate),
                valueOf(contractDateCandidate),
                valueOf(companyNameCandidate),
                valueOf(companyInnCandidate),
                valueOf(companyOgrnCandidate),
                valueOf(borrowerNameCandidate),
                passportCandidate == null ? null : passportCandidate.series(),
                passportCandidate == null ? null : passportCandidate.number(),
                valueOf(phoneCandidate),
                valueOf(emailCandidate),
                Map.copyOf(confidence)
        );
    }

    private List<StringCandidate> extractContractNumberCandidates(String text) {
        List<StringCandidate> result = new ArrayList<>();
        collectStringCandidates(text, CONTRACT_NUMBER_PATTERN_1, 1, 0.90d, CONTRACT_NUMBER_CONTEXT, result, this::isValidContractNumber);
        collectStringCandidates(text, CONTRACT_NUMBER_PATTERN_2, 1, 0.86d, CONTRACT_NUMBER_CONTEXT, result, this::isValidContractNumber);
        collectStringCandidates(text, CONTRACT_NUMBER_PATTERN_3, 1, 0.82d, CONTRACT_NUMBER_CONTEXT, result, this::isValidContractNumber);
        return result;
    }

    private List<DateCandidate> extractContractDateCandidates(String text) {
        List<DateCandidate> result = new ArrayList<>();
        collectDateCandidates(text, CONTRACT_DATE_PATTERN_1, 1, 0.90d, CONTRACT_DATE_CONTEXT, result, false);
        collectDateCandidates(text, CONTRACT_DATE_PATTERN_3, 1, 0.97d, CONTRACT_DATE_CONTEXT, result, false);
        collectDateCandidates(text, CONTRACT_DATE_PATTERN_2, 1, 0.82d, CONTRACT_DATE_CONTEXT, result, true);
        return result;
    }

    private List<StringCandidate> extractCompanyNameCandidates(String text) {
        List<StringCandidate> result = new ArrayList<>();
        collectStringCandidates(text, COMPANY_FULL_PATTERN, 0, 0.90d, COMPANY_CONTEXT, result, this::isValidCompanyName);
        collectCompanyHeaderCandidates(text, result);
        collectCompanyShortCandidates(text, result);
        return result;
    }

    private void collectCompanyHeaderCandidates(String text, List<StringCandidate> target) {
        Matcher matcher = COMPANY_HEADER_PATTERN.matcher(text);
        while (matcher.find()) {
            String headerMarker = matcher.group(1).trim().toLowerCase(Locale.ROOT);
            String prefix = matcher.group(2).trim().toUpperCase(Locale.ROOT);
            String body = cleanCompanyName(matcher.group(3));
            String value = cleanCompanyName(prefix + " \"" + body + "\"");
            if (!isValidCompanyName(value)) {
                continue;
            }
            if (isLikelyBankingRequisiteContext(text, matcher.start())) {
                continue;
            }
            double baseScore = "кому".equals(headerMarker) ? 0.90d : 0.72d;
            BigDecimal confidence = score(baseScore, contextBoost(text, matcher.start(), COMPANY_CONTEXT), qualityBoost(value));
            target.add(new StringCandidate(value, confidence, matcher.start()));
        }
    }

    private void collectCompanyShortCandidates(String text, List<StringCandidate> target) {
        Matcher matcher = COMPANY_SHORT_PATTERN.matcher(text);
        while (matcher.find()) {
            String prefix = matcher.group(1).trim().toUpperCase(Locale.ROOT);
            String body = cleanCompanyName(matcher.group(2));
            String value = cleanCompanyName(prefix + " \"" + body + "\"");
            if (!isValidCompanyName(value)) {
                continue;
            }
            BigDecimal confidence = score(0.84d, contextBoost(text, matcher.start(), COMPANY_CONTEXT), qualityBoost(value));
            target.add(new StringCandidate(value, confidence, matcher.start()));
        }
    }

    private List<StringCandidate> extractInnCandidates(String text) {
        List<StringCandidate> result = new ArrayList<>();
        collectStringCandidates(text, INN_PATTERN_1, 1, 0.96d, INN_CONTEXT, result, value -> value.matches("\\d{10}|\\d{12}"));
        collectStringCandidates(text, INN_PATTERN_2, 1, 0.92d, INN_CONTEXT, result, value -> value.matches("\\d{10}|\\d{12}"));
        collectStringCandidates(text, INN_PATTERN_3, 1, 0.88d, INN_CONTEXT, result, value -> value.matches("\\d{10}|\\d{12}"));
        return result;
    }

    private List<StringCandidate> extractOgrnCandidates(String text) {
        List<StringCandidate> result = new ArrayList<>();
        collectStringCandidates(text, OGRN_PATTERN_1, 1, 0.95d, OGRN_CONTEXT, result, value -> value.matches("\\d{13}|\\d{15}"));
        collectStringCandidates(text, OGRN_PATTERN_2, 1, 0.90d, OGRN_CONTEXT, result, value -> value.matches("\\d{13}|\\d{15}"));
        collectStringCandidates(text, OGRN_PATTERN_3, 1, 0.86d, OGRN_CONTEXT, result, value -> value.matches("\\d{13}|\\d{15}"));
        return result;
    }

    private List<StringCandidate> extractBorrowerNameCandidates(String text) {
        List<StringCandidate> result = new ArrayList<>();
        collectStringCandidates(text, BORROWER_NAME_PATTERN_1, 1, 0.90d, BORROWER_CONTEXT, result, this::isValidPersonName);
        collectStringCandidates(text, BORROWER_NAME_PATTERN_2, 1, 0.85d, BORROWER_CONTEXT, result, this::isValidPersonName);
        collectStringCandidates(text, BORROWER_NAME_PATTERN_3, 1, 0.88d, BORROWER_CONTEXT, result, this::isValidPersonName);
        return result;
    }

    private List<PassportCandidate> extractPassportCandidates(String text) {
        List<PassportCandidate> result = new ArrayList<>();
        Matcher matcher1 = PASSPORT_PATTERN_1.matcher(text);
        while (matcher1.find()) {
            String series = firstNonBlank(matcher1.group(1), matcher1.group(3));
            String number = firstNonBlank(matcher1.group(2), matcher1.group(4));
            addPassportCandidate(text, matcher1.start(), series, number, 0.92d, result, true);
        }

        Matcher matcher2 = PASSPORT_PATTERN_2.matcher(text);
        while (matcher2.find()) {
            addPassportCandidate(text, matcher2.start(), matcher2.group(1), matcher2.group(2), 0.88d, result, true);
        }

        Matcher matcher3 = PASSPORT_PATTERN_3.matcher(text);
        while (matcher3.find()) {
            addPassportCandidate(text, matcher3.start(), matcher3.group(1), matcher3.group(2), 0.64d, result, true);
        }
        return result;
    }

    private void addPassportCandidate(
            String text,
            int position,
            String rawSeries,
            String rawNumber,
            double baseScore,
            List<PassportCandidate> target,
            boolean contextRequired
    ) {
        String series = sanitizeDigits(rawSeries);
        String number = sanitizeDigits(rawNumber);
        if (series == null || number == null || !series.matches("\\d{4}") || !number.matches("\\d{6}")) {
            return;
        }
        BigDecimal boost = contextBoost(text, position, PASSPORT_CONTEXT);
        if (contextRequired && boost.compareTo(BigDecimal.valueOf(0.03d)) < 0) {
            return;
        }
        if (isLikelyInnOrOgrnContext(text, position) && !hasContextMarker(text, position, PASSPORT_CONTEXT, 45)) {
            return;
        }
        BigDecimal confidence = score(baseScore, boost, BigDecimal.valueOf(0.02d));
        target.add(new PassportCandidate(series, number, confidence, position));
    }

    private List<StringCandidate> extractPhoneCandidates(String text) {
        List<StringCandidate> result = new ArrayList<>();
        collectPhoneCandidates(text, PHONE_PATTERN_1, 1, 0.88d, true, result);
        collectPhoneCandidates(text, PHONE_PATTERN_2, 0, 0.80d, true, result);
        collectPhoneCandidates(text, PHONE_PATTERN_3, 0, 0.78d, true, result);
        return result;
    }

    private void collectPhoneCandidates(
            String text,
            Pattern pattern,
            int group,
            double baseScore,
            boolean requireContext,
            List<StringCandidate> target
    ) {
        Matcher matcher = pattern.matcher(text);
        while (matcher.find()) {
            String normalizedPhone = normalizePhone(matcher.group(group));
            if (normalizedPhone == null) {
                continue;
            }
            BigDecimal boost = contextBoost(text, matcher.start(), PHONE_CONTEXT);
            if (requireContext && boost.compareTo(BigDecimal.valueOf(0.03d)) < 0) {
                continue;
            }

            BigDecimal quality = normalizedPhone.startsWith("+7800")
                    ? BigDecimal.valueOf(-0.20d)
                    : BigDecimal.valueOf(0.03d);

            BigDecimal confidence = score(baseScore, boost, quality);
            target.add(new StringCandidate(normalizedPhone, confidence, matcher.start()));
        }
    }

    private List<StringCandidate> extractEmailCandidates(String text) {
        List<StringCandidate> result = new ArrayList<>();
        Matcher matcher = EMAIL_PATTERN.matcher(text);
        while (matcher.find()) {
            String email = matcher.group(0).trim().toLowerCase(Locale.ROOT);
            if (!isValidEmail(email)) {
                continue;
            }
            BigDecimal confidence = score(0.90d, contextBoost(text, matcher.start(), EMAIL_CONTEXT), qualityBoost(email));
            result.add(new StringCandidate(email, confidence, matcher.start()));
        }
        return result;
    }

    private void collectStringCandidates(
            String text,
            Pattern pattern,
            int group,
            double baseScore,
            List<String> contextMarkers,
            List<StringCandidate> target,
            ValueValidator validator
    ) {
        Matcher matcher = pattern.matcher(text);
        while (matcher.find()) {
            String value = cleanValue(matcher.group(group));
            if (!validator.isValid(value)) {
                continue;
            }
            BigDecimal confidence = score(baseScore, contextBoost(text, matcher.start(), contextMarkers), qualityBoost(value));
            target.add(new StringCandidate(value, confidence, matcher.start()));
        }
    }

    private void collectDateCandidates(
            String text,
            Pattern pattern,
            int group,
            double baseScore,
            List<String> contextMarkers,
            List<DateCandidate> target,
            boolean contextRequired
    ) {
        Matcher matcher = pattern.matcher(text);
        while (matcher.find()) {
            LocalDate date = parseDate(matcher.group(group));
            if (date == null) {
                continue;
            }
            if (isLikelyLawReference(text, matcher.start())) {
                continue;
            }
            BigDecimal contextBoost = contextBoost(text, matcher.start(), contextMarkers);
            if (contextRequired && contextBoost.compareTo(BigDecimal.valueOf(0.03d)) < 0) {
                continue;
            }
            BigDecimal confidence = score(baseScore, contextBoost, BigDecimal.valueOf(0.02d));
            target.add(new DateCandidate(date, confidence, matcher.start()));
        }
    }

    private BigDecimal contextBoost(String text, int position, List<String> contextMarkers) {
        int start = Math.max(0, position - 70);
        int end = Math.min(text.length(), position + 70);
        String around = text.substring(start, end).toLowerCase(Locale.ROOT);
        for (String marker : contextMarkers) {
            if (around.contains(marker.toLowerCase(Locale.ROOT))) {
                return BigDecimal.valueOf(0.10d);
            }
        }
        return BigDecimal.ZERO;
    }

    private boolean hasContextMarker(String text, int position, List<String> markers, int radius) {
        int start = Math.max(0, position - Math.max(1, radius));
        int end = Math.min(text.length(), position + Math.max(1, radius));
        String around = text.substring(start, end).toLowerCase(Locale.ROOT);
        for (String marker : markers) {
            if (around.contains(marker.toLowerCase(Locale.ROOT))) {
                return true;
            }
        }
        return false;
    }

    private boolean isLikelyInnOrOgrnContext(String text, int position) {
        int start = Math.max(0, position - 24);
        int end = Math.min(text.length(), position + 24);
        String around = text.substring(start, end).toLowerCase(Locale.ROOT);
        return around.contains("инн") || around.contains("огрн");
    }

    private boolean isLikelyBankingRequisiteContext(String text, int position) {
        int start = Math.max(0, position - 40);
        int end = Math.min(text.length(), position + 80);
        String around = text.substring(start, end).toLowerCase(Locale.ROOT);
        return around.contains("банк")
                || around.contains("бик")
                || around.contains("р/с")
                || around.contains("к/с")
                || around.contains("расчетный счет")
                || around.contains("кор. счет");
    }

    private boolean isLikelyLawReference(String text, int position) {
        int start = Math.max(0, position - 180);
        int end = Math.min(text.length(), position + 20);
        String around = text.substring(start, end).toLowerCase(Locale.ROOT);
        boolean hasLawMarker = LAW_REFERENCE_CONTEXT_PATTERN.matcher(around).find();
        if (!hasLawMarker) {
            return false;
        }
        if (around.contains("договор")
                || around.contains("номер договора")
                || around.contains("индивидуальн")
                || around.contains("займа")
                || around.contains("кредита")) {
            return false;
        }
        return true;
    }

    private BigDecimal qualityBoost(String value) {
        if (value == null || value.isBlank()) {
            return BigDecimal.ZERO;
        }
        int length = value.length();
        if (length >= 8 && length <= 40) {
            return BigDecimal.valueOf(0.04d);
        }
        if (length > 80) {
            return BigDecimal.valueOf(-0.08d);
        }
        return BigDecimal.valueOf(0.01d);
    }

    private BigDecimal score(double base, BigDecimal... modifiers) {
        BigDecimal result = BigDecimal.valueOf(base);
        if (modifiers != null) {
            for (BigDecimal modifier : modifiers) {
                if (modifier != null) {
                    result = result.add(modifier);
                }
            }
        }
        if (result.compareTo(BigDecimal.ZERO) < 0) {
            return BigDecimal.ZERO.setScale(4, RoundingMode.HALF_UP);
        }
        if (result.compareTo(BigDecimal.valueOf(0.99d)) > 0) {
            return BigDecimal.valueOf(0.99d);
        }
        return result.setScale(4, RoundingMode.HALF_UP);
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

    private LocalDate parseDate(String rawDate) {
        if (rawDate == null || rawDate.isBlank()) {
            return null;
        }
        String normalized = rawDate.replace('/', '.').replace('-', '.');
        for (DateTimeFormatter formatter : DATE_FORMATTERS) {
            try {
                return LocalDate.parse(normalized, formatter);
            } catch (DateTimeParseException ignored) {
                // try next
            }
        }
        return null;
    }

    private String normalizePhone(String rawPhone) {
        if (rawPhone == null || rawPhone.isBlank()) {
            return null;
        }
        String digits = rawPhone.replaceAll("\\D", "");
        if (digits.length() == 10 && digits.startsWith("9")) {
            return "+7" + digits;
        }
        if (digits.length() == 11) {
            if (digits.startsWith("89") || digits.startsWith("79")) {
                return "+7" + digits.substring(1);
            }
        }
        return null;
    }

    private boolean isValidContractNumber(String value) {
        if (value == null || value.isBlank()) {
            return false;
        }
        String token = value.toUpperCase(Locale.ROOT);
        if (token.contains("ФЗ") || token.contains("СТ")) {
            return false;
        }
        return token.matches("[\\p{L}\\d\\-/]{4,30}");
    }

    private boolean isValidCompanyName(String value) {
        if (value == null || value.isBlank()) {
            return false;
        }
        String normalized = value.replaceAll("\\s+", " ").trim();
        return normalized.length() >= 5 && normalized.length() <= 180;
    }

    private boolean isValidPersonName(String value) {
        if (value == null || value.isBlank()) {
            return false;
        }
        if (!value.matches("(?u)[А-ЯЁ][а-яё\\-]+\\s+[А-ЯЁ][а-яё\\-]+\\s+[А-ЯЁ][а-яё\\-]+")) {
            return false;
        }
        String[] parts = value.toLowerCase(Locale.ROOT).split("\\s+");
        if (parts.length != 3) {
            return false;
        }
        List<String> banned = List.of("гражданин", "гражданка", "россии", "россия", "заемщик", "заявитель", "клиент");
        for (String part : parts) {
            if (banned.contains(part)) {
                return false;
            }
        }
        return true;
    }

    private boolean isValidEmail(String value) {
        if (value == null || value.isBlank()) {
            return false;
        }
        return value.contains("@") && !value.endsWith("@");
    }

    private String cleanCompanyName(String value) {
        if (value == null || value.isBlank()) {
            return null;
        }
        String cleaned = value
                .replaceAll("[\\n\\r\\t]+", " ")
                .replaceAll("\\s{2,}", " ")
                .replaceAll("([,;:\\(]).*$", "")
                .replaceAll("^[\"«']+|[\"»']+$", "")
                .trim();
        return cleaned.length() > 180 ? cleaned.substring(0, 180).trim() : cleaned;
    }

    private String cleanValue(String value) {
        if (value == null || value.isBlank()) {
            return null;
        }
        String cleaned = value
                .replace('\u00A0', ' ')
                .replaceAll("[\\n\\r\\t]+", " ")
                .replaceAll("\\s{2,}", " ")
                .trim();
        return cleaned.isBlank() ? null : cleaned;
    }

    private String sanitizeDigits(String value) {
        if (value == null || value.isBlank()) {
            return null;
        }
        String digits = value.replaceAll("\\D", "");
        return digits.isBlank() ? null : digits;
    }

    private String firstNonBlank(String... values) {
        if (values == null) {
            return null;
        }
        for (String value : values) {
            if (value != null && !value.isBlank()) {
                return value.trim();
            }
        }
        return null;
    }

    private StringCandidate bestStringCandidate(List<StringCandidate> candidates) {
        return candidates.stream()
                .max(Comparator.comparing(StringCandidate::confidence).thenComparing(c -> -c.position()))
                .orElse(null);
    }

    private DateCandidate bestDateCandidate(List<DateCandidate> candidates) {
        List<DateCandidate> effective = candidates;
        List<DateCandidate> recent = candidates.stream()
                .filter(candidate -> candidate.value() != null && candidate.value().getYear() >= 2018)
                .toList();
        if (!recent.isEmpty()) {
            effective = recent;
        }
        return effective.stream()
                .max(Comparator.comparing(DateCandidate::confidence).thenComparing(c -> -c.position()))
                .orElse(null);
    }

    private PassportCandidate bestPassportCandidate(List<PassportCandidate> candidates) {
        return candidates.stream()
                .max(Comparator.comparing(PassportCandidate::confidence).thenComparing(c -> -c.position()))
                .orElse(null);
    }

    private String valueOf(StringCandidate candidate) {
        return candidate == null ? null : candidate.value();
    }

    private LocalDate valueOf(DateCandidate candidate) {
        return candidate == null ? null : candidate.value();
    }

    private BigDecimal confidenceOf(StringCandidate candidate) {
        return candidate == null ? BigDecimal.ZERO.setScale(4, RoundingMode.HALF_UP) : candidate.confidence();
    }

    private BigDecimal confidenceOf(DateCandidate candidate) {
        return candidate == null ? BigDecimal.ZERO.setScale(4, RoundingMode.HALF_UP) : candidate.confidence();
    }

    private BigDecimal confidenceOf(PassportCandidate candidate) {
        return candidate == null ? BigDecimal.ZERO.setScale(4, RoundingMode.HALF_UP) : candidate.confidence();
    }

    private interface ValueValidator {
        boolean isValid(String value);
    }

    private record StringCandidate(String value, BigDecimal confidence, int position) {
    }

    private record DateCandidate(LocalDate value, BigDecimal confidence, int position) {
    }

    private record PassportCandidate(String series, String number, BigDecimal confidence, int position) {
    }
}
