package com.helpzaim.refund.tools;

import com.fasterxml.jackson.core.type.TypeReference;
import com.fasterxml.jackson.databind.ObjectMapper;
import com.helpzaim.refund.RefundServiceApplication;
import com.helpzaim.refund.bundleanalysis.model.BundleAnalysisResult;
import com.helpzaim.refund.bundleanalysis.model.BundleDocumentInput;
import com.helpzaim.refund.bundleanalysis.service.DocumentBundleAnalysisService;
import org.springframework.boot.WebApplicationType;
import org.springframework.boot.builder.SpringApplicationBuilder;
import org.springframework.context.ConfigurableApplicationContext;

import java.nio.file.Files;
import java.nio.file.Path;
import java.util.LinkedHashMap;
import java.util.List;
import java.util.Map;

public final class LaravelBundleAnalysisRunner {

    private static final ObjectMapper OBJECT_MAPPER = new ObjectMapper();

    private LaravelBundleAnalysisRunner() {
    }

    public static void main(String[] args) throws Exception {
        String manifestArg = args.length >= 1 ? args[0] : System.getProperty("helpzaim.bundleManifest");
        String outputArg = args.length >= 2 ? args[1] : System.getProperty("helpzaim.output");

        if (manifestArg == null || manifestArg.isBlank() || outputArg == null || outputArg.isBlank()) {
            throw new IllegalArgumentException("Usage: LaravelBundleAnalysisRunner <manifest-json> <output-json>");
        }

        Path manifestFile = Path.of(manifestArg).toAbsolutePath().normalize();
        Path outputFile = Path.of(outputArg).toAbsolutePath().normalize();
        Files.createDirectories(outputFile.getParent());

        List<Map<String, Object>> manifest = OBJECT_MAPPER.readValue(manifestFile.toFile(), new TypeReference<>() {
        });
        List<BundleDocumentInput> documents = manifest.stream()
                .map(entry -> new BundleDocumentInput(
                        asString(entry.get("path"), null),
                        asString(entry.get("original_name"), null),
                        asString(entry.get("mime"), null),
                        asString(entry.get("role_key"), null),
                        asString(entry.get("role_label"), null)
                ))
                .toList();

        Map<String, Object> payload = new LinkedHashMap<>();
        String datasourceUrl = "jdbc:h2:mem:helpzaim_bundle_cli_" + System.nanoTime() + ";MODE=PostgreSQL;DB_CLOSE_DELAY=-1";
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
            DocumentBundleAnalysisService bundleAnalysisService = context.getBean(DocumentBundleAnalysisService.class);
            BundleAnalysisResult bundleResult = bundleAnalysisService.analyze(documents);
            Map<String, Object> analysisPayload = bundleAnalysisService.toPayload(bundleResult);

            payload.put("rawText", bundleResult.rawText());
            payload.put("normalizedText", bundleResult.normalizedText());
            payload.put("pageCount", bundleResult.pageCount());
            payload.put("extractionConfidence", bundleResult.extractionConfidence());
            payload.put("source", bundleResult.source());
            payload.put("analysisPayload", analysisPayload);
            payload.put("analysisVersion", bundleResult.version());
            payload.put("analysisConfidence", bundleResult.confidence());
        } catch (Throwable throwable) {
            payload.put("error", sanitizeMessage(throwable));
        }

        OBJECT_MAPPER.writeValue(outputFile.toFile(), payload);
    }

    private static String asString(Object value, String fallback) {
        if (value instanceof String text && !text.isBlank()) {
            return text;
        }
        return fallback;
    }

    private static String sanitizeMessage(Throwable throwable) {
        String message = throwable.getMessage();
        if (message == null || message.isBlank()) {
            return throwable.getClass().getSimpleName();
        }
        return message.trim();
    }
}
