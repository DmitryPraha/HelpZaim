package com.helpzaim.refund.tools;

import com.fasterxml.jackson.databind.ObjectMapper;
import com.fasterxml.jackson.databind.SerializationFeature;
import com.helpzaim.refund.contractanalysis.model.ContractFieldExtractionResult;
import com.helpzaim.refund.contractanalysis.model.DocumentTypeClassificationResult;
import com.helpzaim.refund.contractanalysis.service.impl.ContractFieldExtractorImpl;
import com.helpzaim.refund.contractanalysis.service.impl.DocumentTypeClassifierImpl;
import com.helpzaim.refund.persistence.entity.UploadedFileEntity;
import com.helpzaim.refund.textextraction.model.ExtractionResult;
import com.helpzaim.refund.textextraction.service.OcrService;
import com.helpzaim.refund.textextraction.service.TextExtractionService;
import com.helpzaim.refund.textextraction.service.impl.OcrServiceImpl;
import com.helpzaim.refund.textextraction.service.impl.TextExtractionServiceImpl;

import java.math.BigDecimal;
import java.math.RoundingMode;
import java.nio.file.Files;
import java.nio.file.Path;
import java.time.LocalDateTime;
import java.time.format.DateTimeFormatter;
import java.util.ArrayList;
import java.util.Comparator;
import java.util.LinkedHashMap;
import java.util.List;
import java.util.Locale;
import java.util.Map;

public final class ExtractionCoreEvaluationRunner {

    private static final DateTimeFormatter OUTPUT_TS = DateTimeFormatter.ofPattern("yyyyMMdd_HHmmss");
    private static final List<String> TRACKED_FIELDS = List.of(
            "contract_number",
            "contract_date",
            "company_name",
            "company_inn",
            "company_ogrn",
            "borrower_name",
            "passport_series",
            "passport_number",
            "phone",
            "email"
    );

    private ExtractionCoreEvaluationRunner() {
    }

    public static void main(String[] args) throws Exception {
        if (args.length == 0) {
            throw new IllegalArgumentException("Usage: ExtractionCoreEvaluationRunner <contracts-dir>");
        }

        Path sourceDir = Path.of(args[0]).toAbsolutePath().normalize();
        if (!Files.isDirectory(sourceDir)) {
            throw new IllegalArgumentException("Directory not found: " + sourceDir);
        }

        ObjectMapper mapper = new ObjectMapper().enable(SerializationFeature.INDENT_OUTPUT);
        DocumentTypeClassifierImpl classifier = new DocumentTypeClassifierImpl(mapper);
        ContractFieldExtractorImpl extractor = new ContractFieldExtractorImpl();
        OcrService ocrService = new OcrServiceImpl();
        TextExtractionService extractionService = new TextExtractionServiceImpl(ocrService);

        List<Path> files = Files.walk(sourceDir)
                .filter(Files::isRegularFile)
                .sorted(Comparator.comparing(Path::toString))
                .toList();

        Map<String, Integer> filledByField = new LinkedHashMap<>();
        Map<String, BigDecimal> confidenceSumByField = new LinkedHashMap<>();
        for (String field : TRACKED_FIELDS) {
            filledByField.put(field, 0);
            confidenceSumByField.put(field, BigDecimal.ZERO);
        }

        List<Map<String, Object>> fileResults = new ArrayList<>();
        Map<String, Integer> documentTypeCounters = new LinkedHashMap<>();

        for (Path file : files) {
            ExtractionResult extractionResult = extractText(file, extractionService);
            String normalized = extractionResult.normalizedText();

            DocumentTypeClassificationResult typeResult = classifier.classify(normalized);
            ContractFieldExtractionResult fieldResult = extractor.extract(normalized);

            documentTypeCounters.merge(typeResult.documentType().name(), 1, Integer::sum);
            accumulateFieldStats(fieldResult, filledByField, confidenceSumByField);

            Map<String, Object> row = new LinkedHashMap<>();
            row.put("file", file.getFileName().toString());
            row.put("sizeBytes", Files.size(file));
            row.put("textLength", normalized.length());
            row.put("analysisSource", extractionResult.source());
            row.put("extractionConfidence", extractionResult.confidence());
            row.put("documentType", typeResult.documentType().name());
            row.put("documentTypeConfidence", typeResult.confidence());
            row.put("documentTypeKeywords", typeResult.matchedKeywords());
            row.put("contract_number", fieldResult.contractNumber());
            row.put("contract_date", fieldResult.contractDate() == null ? null : fieldResult.contractDate().toString());
            row.put("company_name", fieldResult.companyName());
            row.put("company_inn", fieldResult.companyInn());
            row.put("company_ogrn", fieldResult.companyOgrn());
            row.put("borrower_name", fieldResult.borrowerName());
            row.put("passport_series", fieldResult.passportSeries());
            row.put("passport_number", fieldResult.passportNumber());
            row.put("phone", fieldResult.phone());
            row.put("email", fieldResult.email());
            row.put("field_confidence", fieldResult.fieldConfidence());
            fileResults.add(row);
        }

        Map<String, Object> summary = new LinkedHashMap<>();
        summary.put("generatedAt", LocalDateTime.now().toString());
        summary.put("sourceDir", sourceDir.toString());
        summary.put("filesTotal", files.size());
        summary.put("documentTypeDistribution", documentTypeCounters);
        summary.put("filledByField", filledByField);
        summary.put("avgConfidenceByField", calculateAverages(filledByField, confidenceSumByField));

        Map<String, Object> report = new LinkedHashMap<>();
        report.put("summary", summary);
        report.put("files", fileResults);

        Path output = Path.of("/tmp/helpzaim_extraction_core_eval_" + OUTPUT_TS.format(LocalDateTime.now()) + ".json");
        mapper.writeValue(output.toFile(), report);
        System.out.println("Extraction core report: " + output);
    }

    private static ExtractionResult extractText(Path filePath, TextExtractionService extractionService) {
        UploadedFileEntity uploadedFile = new UploadedFileEntity();
        uploadedFile.setStoragePath(filePath.toAbsolutePath().toString());
        uploadedFile.setMimeType(detectMime(filePath));
        return extractionService.extract(uploadedFile);
    }

    private static void accumulateFieldStats(
            ContractFieldExtractionResult result,
            Map<String, Integer> filledByField,
            Map<String, BigDecimal> confidenceSumByField
    ) {
        Map<String, Object> values = new LinkedHashMap<>();
        values.put("contract_number", result.contractNumber());
        values.put("contract_date", result.contractDate());
        values.put("company_name", result.companyName());
        values.put("company_inn", result.companyInn());
        values.put("company_ogrn", result.companyOgrn());
        values.put("borrower_name", result.borrowerName());
        values.put("passport_series", result.passportSeries());
        values.put("passport_number", result.passportNumber());
        values.put("phone", result.phone());
        values.put("email", result.email());

        for (String field : TRACKED_FIELDS) {
            Object value = values.get(field);
            if (value != null) {
                if (!(value instanceof String s) || !s.isBlank()) {
                    filledByField.put(field, filledByField.getOrDefault(field, 0) + 1);
                }
            }
            BigDecimal confidence = result.fieldConfidence().getOrDefault(field, BigDecimal.ZERO);
            confidenceSumByField.put(field, confidenceSumByField.getOrDefault(field, BigDecimal.ZERO).add(confidence));
        }
    }

    private static Map<String, BigDecimal> calculateAverages(
            Map<String, Integer> filledByField,
            Map<String, BigDecimal> confidenceSumByField
    ) {
        Map<String, BigDecimal> result = new LinkedHashMap<>();
        for (String field : TRACKED_FIELDS) {
            int count = filledByField.getOrDefault(field, 0);
            BigDecimal sum = confidenceSumByField.getOrDefault(field, BigDecimal.ZERO);
            if (count == 0) {
                result.put(field, BigDecimal.ZERO.setScale(4, RoundingMode.HALF_UP));
            } else {
                result.put(field, sum.divide(BigDecimal.valueOf(count), 4, RoundingMode.HALF_UP));
            }
        }
        return result;
    }

    private static String detectMime(Path filePath) {
        String name = filePath.toString().toLowerCase(Locale.ROOT);
        if (name.endsWith(".pdf")) {
            return "application/pdf";
        }
        if (name.endsWith(".docx")) {
            return "application/vnd.openxmlformats-officedocument.wordprocessingml.document";
        }
        if (name.endsWith(".doc")) {
            return "application/msword";
        }
        if (name.endsWith(".rtf")) {
            return "application/rtf";
        }
        if (name.endsWith(".png")) {
            return "image/png";
        }
        if (name.endsWith(".jpg") || name.endsWith(".jpeg")) {
            return "image/jpeg";
        }
        return "application/octet-stream";
    }

    private static String normalize(String text) {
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
}
