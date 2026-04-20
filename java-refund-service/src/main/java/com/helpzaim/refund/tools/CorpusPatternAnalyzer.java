package com.helpzaim.refund.tools;

import com.fasterxml.jackson.databind.ObjectMapper;
import com.fasterxml.jackson.databind.SerializationFeature;
import org.apache.pdfbox.Loader;
import org.apache.pdfbox.pdmodel.PDDocument;
import org.apache.pdfbox.text.PDFTextStripper;
import org.apache.tika.exception.TikaException;
import org.apache.tika.metadata.Metadata;
import org.apache.tika.parser.AutoDetectParser;
import org.apache.tika.parser.ParseContext;
import org.apache.tika.parser.ocr.TesseractOCRConfig;
import org.apache.tika.sax.BodyContentHandler;
import org.xml.sax.SAXException;

import java.io.IOException;
import java.io.InputStream;
import java.nio.file.Files;
import java.nio.file.Path;
import java.time.LocalDateTime;
import java.time.format.DateTimeFormatter;
import java.util.ArrayList;
import java.util.Comparator;
import java.util.LinkedHashMap;
import java.util.LinkedHashSet;
import java.util.List;
import java.util.Locale;
import java.util.Map;
import java.util.regex.Matcher;
import java.util.regex.Pattern;
import java.util.stream.Collectors;

public final class CorpusPatternAnalyzer {

    private static final AutoDetectParser PARSER = new AutoDetectParser();
    private static final DateTimeFormatter FILE_TS = DateTimeFormatter.ofPattern("yyyyMMdd_HHmmss");

    private static final Pattern CONTRACT_NUMBER = Pattern.compile("(?iu)(договор[а-я\\s]*)?(№|N|No\\.?|#)\\s*([A-Za-zА-Яа-я0-9\\-/]{5,})");
    private static final Pattern CONTRACT_DATE = Pattern.compile("(?iu)(от\\s*)?(\\d{2}[./-]\\d{2}[./-]\\d{4})");
    private static final Pattern INN = Pattern.compile("(?iu)\\bИНН\\s*[:№]?\\s*(\\d{10}|\\d{12})\\b");
    private static final Pattern COMPANY = Pattern.compile("(?iu)\\b(ООО|АО|ПАО|САО|НАО|ЗАО|МКК|МФК)\\s*[«\"']?([\\p{L}\\d\\s\\-\\.]{2,140})");
    private static final Pattern AMOUNT = Pattern.compile("(?iu)(стоимость|сумма|страхов[а-я\\s]*преми[а-я]*)[^\\d]{0,50}(\\d[\\d\\s]{0,18}(?:[.,]\\d{1,2})?)");

    private static final List<String> SERVICE_KEYWORDS = List.of(
            "страхование",
            "страховая премия",
            "телемедицина",
            "медицинск",
            "юридическ",
            "консультационно-юридическ",
            "рекуррент",
            "дополнительн"
    );

    private static final List<String> CLAIM_SECTION_MARKERS = List.of(
            "заявление",
            "претензия",
            "прошу",
            "требую",
            "на основании",
            "приложени"
    );

    private CorpusPatternAnalyzer() {
    }

    public static void main(String[] args) throws Exception {
        if (args.length == 0) {
            throw new IllegalArgumentException("Usage: CorpusPatternAnalyzer <contracts-dir>");
        }

        Path sourceDir = Path.of(args[0]);
        if (!Files.isDirectory(sourceDir)) {
            throw new IllegalArgumentException("Directory not found: " + sourceDir);
        }

        List<Path> files = Files.walk(sourceDir)
                .filter(Files::isRegularFile)
                .sorted(Comparator.comparing(Path::toString))
                .toList();

        List<Map<String, Object>> perFile = new ArrayList<>();
        Map<String, Integer> counters = new LinkedHashMap<>();
        counters.put("totalFiles", files.size());
        counters.put("parsedNonEmpty", 0);
        counters.put("contractsLikely", 0);
        counters.put("claimsLikely", 0);
        counters.put("hasCompany", 0);
        counters.put("hasInn", 0);
        counters.put("hasContractNumber", 0);
        counters.put("hasContractDate", 0);
        counters.put("hasServices", 0);
        counters.put("hasInsuranceCompany", 0);
        counters.put("hasAgent", 0);
        counters.put("hasAmount", 0);

        for (Path file : files) {
            String text = parse(file);
            String normalized = normalize(text);

            boolean hasText = !normalized.isBlank();
            if (hasText) {
                counters.computeIfPresent("parsedNonEmpty", (k, v) -> v + 1);
            }

            boolean likelyContract = containsAny(normalized, List.of("индивидуальные условия", "договор займа", "заемщик", "займодавец"));
            boolean likelyClaim = containsAny(normalized, List.of("заявление о возврате", "претензия", "прошу вернуть", "требую вернуть"));
            if (likelyContract) {
                counters.computeIfPresent("contractsLikely", (k, v) -> v + 1);
            }
            if (likelyClaim) {
                counters.computeIfPresent("claimsLikely", (k, v) -> v + 1);
            }

            String company = firstMatchGroup(normalized, COMPANY, 0);
            String inn = firstMatchGroup(normalized, INN, 1);
            String contractNo = firstMatchGroup(normalized, CONTRACT_NUMBER, 3);
            String contractDt = firstMatchGroup(normalized, CONTRACT_DATE, 2);
            String amount = firstMatchGroup(normalized, AMOUNT, 2);

            if (company != null) {
                counters.computeIfPresent("hasCompany", (k, v) -> v + 1);
            }
            if (inn != null) {
                counters.computeIfPresent("hasInn", (k, v) -> v + 1);
            }
            if (contractNo != null) {
                counters.computeIfPresent("hasContractNumber", (k, v) -> v + 1);
            }
            if (contractDt != null) {
                counters.computeIfPresent("hasContractDate", (k, v) -> v + 1);
            }
            if (amount != null) {
                counters.computeIfPresent("hasAmount", (k, v) -> v + 1);
            }

            List<String> detectedServices = SERVICE_KEYWORDS.stream()
                    .filter(normalized::contains)
                    .collect(Collectors.toCollection(ArrayList::new));
            if (!detectedServices.isEmpty()) {
                counters.computeIfPresent("hasServices", (k, v) -> v + 1);
            }

            String insurer = containsAny(normalized, List.of("страховщик", "сао", "д2 страхование", "вск"))
                    ? "detected"
                    : null;
            String agent = containsAny(normalized, List.of("альфа партнер", "агент", "субагент", "принципал"))
                    ? "detected"
                    : null;
            if (insurer != null) {
                counters.computeIfPresent("hasInsuranceCompany", (k, v) -> v + 1);
            }
            if (agent != null) {
                counters.computeIfPresent("hasAgent", (k, v) -> v + 1);
            }

            List<String> claimSections = CLAIM_SECTION_MARKERS.stream()
                    .filter(normalized::contains)
                    .collect(Collectors.toCollection(ArrayList::new));

            Map<String, Object> item = new LinkedHashMap<>();
            item.put("file", file.getFileName().toString());
            item.put("size", Files.size(file));
            item.put("likelyContract", likelyContract);
            item.put("likelyClaim", likelyClaim);
            item.put("companySnippet", cut(company));
            item.put("inn", inn);
            item.put("contractNumber", contractNo);
            item.put("contractDate", contractDt);
            item.put("amountSnippet", amount);
            item.put("servicesDetected", detectedServices);
            item.put("insurerDetected", insurer != null);
            item.put("agentDetected", agent != null);
            item.put("claimSectionsDetected", claimSections);
            item.put("textLength", normalized.length());
            perFile.add(item);
        }

        Map<String, Object> report = new LinkedHashMap<>();
        report.put("generatedAt", LocalDateTime.now().toString());
        report.put("sourceDir", sourceDir.toString());
        report.put("summary", counters);
        report.put("files", perFile);
        report.put("sectionTemplateHint", buildSectionHint());

        ObjectMapper objectMapper = new ObjectMapper().enable(SerializationFeature.INDENT_OUTPUT);
        Path out = Path.of("/tmp/helpzaim_corpus_report_" + FILE_TS.format(LocalDateTime.now()) + ".json");
        objectMapper.writeValue(out.toFile(), report);
        System.out.println("Report: " + out);
    }

    private static String parse(Path file) {
        if (file.toString().toLowerCase(Locale.ROOT).endsWith(".pdf")) {
            return parsePdf(file);
        }

        return parseWithTika(file);
    }

    private static String parsePdf(Path file) {
        try (PDDocument document = Loader.loadPDF(file.toFile())) {
            PDFTextStripper stripper = new PDFTextStripper();
            stripper.setSortByPosition(true);
            stripper.setAddMoreFormatting(true);
            stripper.setStartPage(1);
            stripper.setEndPage(document.getNumberOfPages());
            return stripper.getText(document);
        } catch (IOException e) {
            return "";
        }
    }

    private static String parseWithTika(Path file) {
        Metadata metadata = new Metadata();
        BodyContentHandler handler = new BodyContentHandler(-1);
        ParseContext context = new ParseContext();
        TesseractOCRConfig ocrConfig = new TesseractOCRConfig();
        ocrConfig.setSkipOcr(true);
        context.set(TesseractOCRConfig.class, ocrConfig);
        try (InputStream in = Files.newInputStream(file)) {
            PARSER.parse(in, handler, metadata, context);
            return handler.toString();
        } catch (IOException | SAXException | TikaException e) {
            return "";
        }
    }

    private static String normalize(String text) {
        if (text == null || text.isBlank()) {
            return "";
        }
        return text.toLowerCase(Locale.ROOT)
                .replace('\u00A0', ' ')
                .replace('\u2007', ' ')
                .replace('\u202F', ' ')
                .replaceAll("[\\t\\x0B\\f\\r]+", " ")
                .replaceAll(" +", " ")
                .trim();
    }

    private static boolean containsAny(String text, List<String> words) {
        if (text == null || text.isBlank()) {
            return false;
        }
        for (String word : words) {
            if (text.contains(word)) {
                return true;
            }
        }
        return false;
    }

    private static String firstMatchGroup(String text, Pattern pattern, int group) {
        if (text == null || text.isBlank()) {
            return null;
        }
        Matcher matcher = pattern.matcher(text);
        if (matcher.find()) {
            return matcher.group(group);
        }
        return null;
    }

    private static String cut(String text) {
        if (text == null) {
            return null;
        }
        String clean = text.replaceAll("\\s+", " ").trim();
        return clean.length() <= 180 ? clean : clean.substring(0, 180);
    }

    private static Map<String, Object> buildSectionHint() {
        Map<String, Object> hint = new LinkedHashMap<>();
        hint.put("HEADER", List.of("company_name", "inn", "address"));
        hint.put("APPLICANT", List.of("full_name", "passport", "address", "email", "phone"));
        hint.put("CONTRACT", List.of("contract_number", "contract_date", "creditor"));
        hint.put("SERVICES", List.of("insurance", "medical", "legal", "other_extra_services"));
        hint.put("AMOUNT", List.of("total_charged", "service_amounts"));
        hint.put("LEGAL_BASIS", List.of("federal_law_353", "consumer_rights_law", "civil_code"));
        hint.put("CLAIM", List.of("refund_request", "deadline"));
        hint.put("ATTACHMENTS", new ArrayList<>(new LinkedHashSet<>(List.of("passport_copy", "contract_copy", "payment_proof"))));
        return hint;
    }
}
