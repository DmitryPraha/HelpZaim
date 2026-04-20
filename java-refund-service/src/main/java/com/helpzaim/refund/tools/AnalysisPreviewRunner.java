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
import java.util.Map;

public final class AnalysisPreviewRunner {

    private AnalysisPreviewRunner() {
    }

    public static void main(String[] args) throws Exception {
        if (args.length == 0) {
            throw new IllegalArgumentException("Usage: AnalysisPreviewRunner <file-path>");
        }

        Path file = Path.of(args[0]).toAbsolutePath().normalize();
        if (!Files.isRegularFile(file)) {
            throw new IllegalArgumentException("File not found: " + file);
        }

        try (ConfigurableApplicationContext context = new SpringApplicationBuilder(RefundServiceApplication.class)
                .profiles("bridge-local")
                .web(WebApplicationType.NONE)
                .run()) {
            TextExtractionService textExtractionService = context.getBean(TextExtractionService.class);
            ContractAnalysisService contractAnalysisService = context.getBean(ContractAnalysisService.class);
            ObjectMapper objectMapper = context.getBean(ObjectMapper.class).copy().enable(SerializationFeature.INDENT_OUTPUT);

            UploadedFileEntity uploadedFile = new UploadedFileEntity();
            uploadedFile.setStoragePath(file.toString());
            uploadedFile.setOriginalName(file.getFileName().toString());

            ExtractionResult extraction = textExtractionService.extract(uploadedFile);
            ContractAnalysisResult analysis = contractAnalysisService.analyze(extraction.normalizedText());
            Map<String, Object> payload = objectMapper.readValue(analysis.payloadJson(), new TypeReference<>() {
            });

            System.out.println(objectMapper.writeValueAsString(Map.of(
                    "source", extraction.source(),
                    "pageCount", extraction.pageCount(),
                    "extractionConfidence", extraction.confidence(),
                    "analysisConfidence", analysis.confidence(),
                    "payload", payload
            )));
        }
    }
}
