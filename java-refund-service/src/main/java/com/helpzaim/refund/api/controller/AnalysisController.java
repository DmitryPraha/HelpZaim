package com.helpzaim.refund.api.controller;

import com.helpzaim.refund.api.dto.AnalysisBridgeResponse;
import com.helpzaim.refund.bundleanalysis.model.BundleAnalysisResult;
import com.helpzaim.refund.bundleanalysis.model.BundleDocumentInput;
import com.helpzaim.refund.bundleanalysis.service.DocumentBundleAnalysisService;
import com.helpzaim.refund.common.exception.InvalidRequestException;
import org.springframework.http.MediaType;
import org.springframework.web.bind.annotation.PostMapping;
import org.springframework.web.bind.annotation.RequestMapping;
import org.springframework.web.bind.annotation.RestController;
import org.springframework.web.multipart.MultipartFile;
import org.springframework.web.multipart.MultipartHttpServletRequest;

import java.io.IOException;
import java.nio.file.Files;
import java.nio.file.Path;
import java.util.ArrayList;
import java.util.List;
import java.util.Map;

@RestController
@RequestMapping("/api/v1/internal/analysis")
public class AnalysisController {

    private final DocumentBundleAnalysisService documentBundleAnalysisService;

    public AnalysisController(DocumentBundleAnalysisService documentBundleAnalysisService) {
        this.documentBundleAnalysisService = documentBundleAnalysisService;
    }

    @PostMapping(consumes = MediaType.MULTIPART_FORM_DATA_VALUE)
    public AnalysisBridgeResponse analyze(MultipartHttpServletRequest request) throws IOException {
        List<MultipartFile> submittedFiles = request.getMultiFileMap().values().stream()
                .flatMap(List::stream)
                .filter(current -> current != null && !current.isEmpty())
                .toList();
        if (submittedFiles.isEmpty()) {
            throw new InvalidRequestException("File is required");
        }

        List<Path> tempFiles = new ArrayList<>();

        try {
            List<BundleDocumentInput> documents = new ArrayList<>();
            for (MultipartFile submittedFile : submittedFiles) {
                String originalName = submittedFile.getOriginalFilename();
                String suffix = resolveSuffix(originalName);
                Path tempFile = Files.createTempFile("helpzaim-analysis-", suffix);
                submittedFile.transferTo(tempFile);
                tempFiles.add(tempFile);
                documents.add(new BundleDocumentInput(
                        tempFile.toAbsolutePath().toString(),
                        originalName,
                        submittedFile.getContentType(),
                        null,
                        null
                ));
            }

            BundleAnalysisResult bundleResult = documentBundleAnalysisService.analyze(documents);
            Map<String, Object> analysisPayload = documentBundleAnalysisService.toPayload(bundleResult);

            return new AnalysisBridgeResponse(
                    bundleResult.rawText(),
                    bundleResult.normalizedText(),
                    bundleResult.pageCount(),
                    bundleResult.extractionConfidence(),
                    bundleResult.source(),
                    analysisPayload,
                    asString(analysisPayload.get("version"), bundleResult.version()),
                    bundleResult.confidence()
            );
        } finally {
            for (Path tempFile : tempFiles) {
                Files.deleteIfExists(tempFile);
            }
        }
    }

    private String asString(Object value, String fallback) {
        if (value instanceof String text && !text.isBlank()) {
            return text;
        }

        return fallback;
    }

    private String resolveSuffix(String originalName) {
        if (originalName == null || originalName.isBlank() || !originalName.contains(".")) {
            return ".bin";
        }
        return originalName.substring(originalName.lastIndexOf('.'));
    }
}
