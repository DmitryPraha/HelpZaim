package com.helpzaim.refund.tools;

import com.fasterxml.jackson.core.type.TypeReference;
import com.fasterxml.jackson.databind.ObjectMapper;
import com.fasterxml.jackson.databind.SerializationFeature;
import com.helpzaim.refund.RefundServiceApplication;
import com.helpzaim.refund.contractanalysis.model.ContractAnalysisResult;
import com.helpzaim.refund.contractanalysis.service.ContractAnalysisService;
import com.helpzaim.refund.persistence.entity.UploadedFileEntity;
import com.helpzaim.refund.textextraction.model.ExtractionResult;
import com.helpzaim.refund.textextraction.service.TextExtractionService;
import org.springframework.boot.WebApplicationType;
import org.springframework.boot.builder.SpringApplicationBuilder;
import org.springframework.context.ConfigurableApplicationContext;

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

public final class CorpusAnalysisRunner {

    private static final DateTimeFormatter OUTPUT_TS = DateTimeFormatter.ofPattern("yyyyMMdd_HHmmss");

    private CorpusAnalysisRunner() {
    }

    public static void main(String[] args) throws Exception {
        if (args.length == 0) {
            throw new IllegalArgumentException("Usage: CorpusAnalysisRunner <contracts-dir>");
        }

        Path sourceDir = Path.of(args[0]).toAbsolutePath().normalize();
        if (!Files.isDirectory(sourceDir)) {
            throw new IllegalArgumentException("Directory not found: " + sourceDir);
        }

        String datasourceUrl = "jdbc:h2:mem:helpzaim_corpus_" + System.nanoTime() + ";MODE=PostgreSQL;DB_CLOSE_DELAY=-1";
        System.setProperty("spring.datasource.url", datasourceUrl);
        System.setProperty("spring.datasource.driver-class-name", "org.h2.Driver");
        System.setProperty("spring.datasource.username", "sa");
        System.setProperty("spring.datasource.password", "");
        System.setProperty("spring.jpa.database-platform", "org.hibernate.dialect.H2Dialect");
        System.setProperty("spring.flyway.enabled", "false");
        System.setProperty("spring.jpa.hibernate.ddl-auto", "update");

        try (ConfigurableApplicationContext context = new SpringApplicationBuilder(RefundServiceApplication.class)
                .profiles("bridge-local")
                .web(WebApplicationType.NONE)
                .run()) {

            TextExtractionService textExtractionService = context.getBean(TextExtractionService.class);
            ContractAnalysisService contractAnalysisService = context.getBean(ContractAnalysisService.class);
            ObjectMapper objectMapper = context.getBean(ObjectMapper.class).copy().enable(SerializationFeature.INDENT_OUTPUT);

            List<Path> files = Files.walk(sourceDir)
                    .filter(Files::isRegularFile)
                    .filter(CorpusAnalysisRunner::isSupported)
                    .sorted(Comparator.comparing(Path::toString))
                    .toList();

            List<Map<String, Object>> rows = new ArrayList<>();
            Map<String, Integer> summary = new LinkedHashMap<>();
            summary.put("files_total", files.size());
            summary.put("completed", 0);
            summary.put("failed", 0);
            summary.put("contracts_detected", 0);
            summary.put("unknown_type", 0);
            summary.put("with_contract_number", 0);
            summary.put("with_company_name", 0);
            summary.put("with_refund_amount", 0);

            for (Path file : files) {
                Map<String, Object> row = new LinkedHashMap<>();
                row.put("file", file.getFileName().toString());
                row.put("path", file.toString());
                row.put("sizeBytes", Files.size(file));

                try {
                    UploadedFileEntity uploadedFile = new UploadedFileEntity();
                    uploadedFile.setStoragePath(file.toString());
                    uploadedFile.setOriginalName(file.getFileName().toString());
                    uploadedFile.setMimeType(detectMime(file));

                    ExtractionResult extractionResult = textExtractionService.extract(uploadedFile);
                    ContractAnalysisResult analysisResult = contractAnalysisService.analyze(extractionResult.normalizedText());
                    Map<String, Object> payload = parsePayload(objectMapper, analysisResult.payloadJson());

                    String documentType = asString(payload.get("documentType"));
                    String contractNumber = asString(payload.get("contractNumber"));
                    String companyName = asString(payload.get("resolvedCompanyName"));
                    if (companyName == null) {
                        companyName = asString(payload.get("companyName"));
                    }
                    String refundAmount = normalizeScalar(payload.get("refund_amount"));
                    List<String> serviceLabels = extractServiceLabels(payload.get("detectedServices"));

                    row.put("status", "completed");
                    row.put("analysisSource", extractionResult.source());
                    row.put("pageCount", extractionResult.pageCount());
                    row.put("extractionConfidence", extractionResult.confidence());
                    row.put("analysisConfidence", analysisResult.confidence());
                    row.put("documentType", documentType);
                    row.put("contractNumber", contractNumber);
                    row.put("contractDate", normalizeScalar(payload.get("contractDate")));
                    row.put("companyName", companyName);
                    row.put("companyInn", normalizeScalar(payload.get("companyInn")));
                    row.put("companyDomain", normalizeScalar(payload.get("resolvedCompanyDomain")));
                    row.put("refundAmount", refundAmount);
                    row.put("insuranceAmount", normalizeScalar(payload.get("insuranceAmount")));
                    row.put("services", serviceLabels);
                    row.put("textLength", extractionResult.normalizedText() == null ? 0 : extractionResult.normalizedText().length());

                    increment(summary, "completed");
                    if (documentType != null && !documentType.equalsIgnoreCase("UNKNOWN")) {
                        increment(summary, "contracts_detected");
                    } else {
                        increment(summary, "unknown_type");
                    }
                    if (contractNumber != null && !contractNumber.isBlank()) {
                        increment(summary, "with_contract_number");
                    }
                    if (companyName != null && !companyName.isBlank()) {
                        increment(summary, "with_company_name");
                    }
                    if (refundAmount != null && !refundAmount.isBlank()) {
                        increment(summary, "with_refund_amount");
                    }
                } catch (Exception exception) {
                    row.put("status", "failed");
                    row.put("error", exception.getMessage());
                    increment(summary, "failed");
                }

                rows.add(row);
            }

            Map<String, Object> report = new LinkedHashMap<>();
            report.put("generatedAt", LocalDateTime.now().toString());
            report.put("sourceDir", sourceDir.toString());
            report.put("summary", summary);
            report.put("files", rows);

            Path output = Path.of("/tmp/helpzaim_corpus_analysis_" + OUTPUT_TS.format(LocalDateTime.now()) + ".json");
            objectMapper.writeValue(output.toFile(), report);

            System.out.println("Corpus analysis report: " + output);
            System.out.println(objectMapper.writeValueAsString(summary));
        }
    }

    private static boolean isSupported(Path file) {
        String name = file.toString().toLowerCase(Locale.ROOT);
        return name.endsWith(".pdf")
                || name.endsWith(".docx")
                || name.endsWith(".doc")
                || name.endsWith(".rtf")
                || name.endsWith(".png")
                || name.endsWith(".jpg")
                || name.endsWith(".jpeg");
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

    private static Map<String, Object> parsePayload(ObjectMapper objectMapper, String payloadJson) throws Exception {
        if (payloadJson == null || payloadJson.isBlank()) {
            return Map.of();
        }

        return objectMapper.readValue(payloadJson, new TypeReference<>() {
        });
    }

    private static void increment(Map<String, Integer> summary, String key) {
        summary.put(key, summary.getOrDefault(key, 0) + 1);
    }

    private static String asString(Object value) {
        return value instanceof String text && !text.isBlank() ? text : null;
    }

    private static String normalizeScalar(Object value) {
        if (value == null) {
            return null;
        }
        if (value instanceof String text) {
            return text.isBlank() ? null : text;
        }
        return String.valueOf(value);
    }

    @SuppressWarnings("unchecked")
    private static List<String> extractServiceLabels(Object value) {
        if (!(value instanceof List<?> list)) {
            return List.of();
        }

        List<String> result = new ArrayList<>();
        for (Object item : list) {
            if (item instanceof Map<?, ?> map) {
                Object name = ((Map<String, Object>) map).get("name");
                if (name instanceof String text && !text.isBlank()) {
                    result.add(text);
                }
            }
        }
        return result;
    }
}
