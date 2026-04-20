package com.helpzaim.refund.tools;

import com.fasterxml.jackson.databind.ObjectMapper;
import com.helpzaim.refund.common.enums.AnalysisSource;
import com.helpzaim.refund.persistence.entity.UploadedFileEntity;
import com.helpzaim.refund.textextraction.model.ExtractionResult;
import com.helpzaim.refund.textextraction.service.OcrService;
import com.helpzaim.refund.textextraction.service.TextExtractionService;
import com.helpzaim.refund.textextraction.service.impl.OcrServiceImpl;
import com.helpzaim.refund.textextraction.service.impl.TextExtractionServiceImpl;

import java.nio.file.Files;
import java.nio.file.Path;
import java.util.LinkedHashMap;
import java.util.Locale;
import java.util.Map;

public final class LaravelExtractionRunner {

    private static final ObjectMapper OBJECT_MAPPER = new ObjectMapper();

    private LaravelExtractionRunner() {
    }

    public static void main(String[] args) throws Exception {
        String inputArg = args.length >= 1 ? args[0] : System.getProperty("helpzaim.input");
        String outputArg = args.length >= 2 ? args[1] : System.getProperty("helpzaim.output");

        if (inputArg == null || inputArg.isBlank() || outputArg == null || outputArg.isBlank()) {
            throw new IllegalArgumentException("Usage: LaravelExtractionRunner <input-file> <output-json>");
        }

        Path inputFile = Path.of(inputArg).toAbsolutePath().normalize();
        Path outputFile = Path.of(outputArg).toAbsolutePath().normalize();
        Files.createDirectories(outputFile.getParent());

        Map<String, Object> payload = new LinkedHashMap<>();
        try {
            UploadedFileEntity uploadedFile = new UploadedFileEntity();
            uploadedFile.setStoragePath(inputFile.toString());
            uploadedFile.setMimeType(detectMime(inputFile));

            OcrService ocrService = new OcrServiceImpl();
            TextExtractionService extractionService = new TextExtractionServiceImpl(ocrService);
            ExtractionResult extractionResult = extractionService.extract(uploadedFile);

            payload.put("status", "completed");
            payload.put("reason", null);
            payload.put("extracted_text", extractionResult.rawText());
            payload.put("normalized_text", extractionResult.normalizedText());
            payload.put("analysis_source", mapAnalysisSource(extractionResult.source()));
            payload.put("ocr_page_count", extractionResult.source() == AnalysisSource.OCR ? extractionResult.pageCount() : 0);
            payload.put("page_count", extractionResult.pageCount());
            payload.put("confidence", extractionResult.confidence());
        } catch (Throwable throwable) {
            payload.put("status", "failed");
            payload.put("reason", sanitizeMessage(throwable));
            payload.put("extracted_text", null);
            payload.put("normalized_text", null);
            payload.put("analysis_source", null);
            payload.put("ocr_page_count", 0);
            payload.put("page_count", 0);
            payload.put("confidence", null);
        }

        OBJECT_MAPPER.writeValue(outputFile.toFile(), payload);
    }

    private static String detectMime(Path filePath) {
        String name = filePath.getFileName().toString().toLowerCase(Locale.ROOT);
        if (name.endsWith(".pdf")) {
            return "application/pdf";
        }
        if (name.endsWith(".png")) {
            return "image/png";
        }
        if (name.endsWith(".jpg") || name.endsWith(".jpeg")) {
            return "image/jpeg";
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
        return "application/octet-stream";
    }

    private static String mapAnalysisSource(AnalysisSource source) {
        if (source == null) {
            return null;
        }
        return switch (source) {
            case PDF_TEXT -> "text_layer";
            case OCR -> "ocr";
            case TIKA -> "tika";
        };
    }

    private static String sanitizeMessage(Throwable throwable) {
        String message = throwable.getMessage();
        if (message == null || message.isBlank()) {
            return throwable.getClass().getSimpleName();
        }
        return message.trim();
    }
}
