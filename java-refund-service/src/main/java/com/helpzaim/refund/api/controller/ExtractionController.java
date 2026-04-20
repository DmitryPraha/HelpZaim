package com.helpzaim.refund.api.controller;

import com.helpzaim.refund.api.dto.ExtractionResponse;
import com.helpzaim.refund.common.exception.InvalidRequestException;
import com.helpzaim.refund.persistence.entity.UploadedFileEntity;
import com.helpzaim.refund.textextraction.model.ExtractionResult;
import com.helpzaim.refund.textextraction.service.TextExtractionService;
import jakarta.validation.constraints.NotNull;
import org.springframework.http.MediaType;
import org.springframework.web.bind.annotation.PostMapping;
import org.springframework.web.bind.annotation.RequestMapping;
import org.springframework.web.bind.annotation.RequestPart;
import org.springframework.web.bind.annotation.RestController;
import org.springframework.web.multipart.MultipartFile;

import java.io.IOException;
import java.nio.file.Files;
import java.nio.file.Path;

@RestController
@RequestMapping("/api/v1/internal/extraction")
public class ExtractionController {

    private final TextExtractionService textExtractionService;

    public ExtractionController(TextExtractionService textExtractionService) {
        this.textExtractionService = textExtractionService;
    }

    @PostMapping(consumes = MediaType.MULTIPART_FORM_DATA_VALUE)
    public ExtractionResponse extract(@RequestPart("file") @NotNull MultipartFile file) throws IOException {
        if (file.isEmpty()) {
            throw new InvalidRequestException("File is required");
        }

        String originalName = file.getOriginalFilename();
        String suffix = resolveSuffix(originalName);
        Path tempFile = Files.createTempFile("helpzaim-extract-", suffix);

        try {
            file.transferTo(tempFile);

            UploadedFileEntity uploadedFile = new UploadedFileEntity();
            uploadedFile.setOriginalName(originalName);
            uploadedFile.setMimeType(file.getContentType());
            uploadedFile.setStoragePath(tempFile.toAbsolutePath().toString());

            ExtractionResult result = textExtractionService.extract(uploadedFile);
            return new ExtractionResponse(
                    result.rawText(),
                    result.normalizedText(),
                    result.pageCount(),
                    result.confidence(),
                    result.source()
            );
        } finally {
            Files.deleteIfExists(tempFile);
        }
    }

    private String resolveSuffix(String originalName) {
        if (originalName == null || originalName.isBlank() || !originalName.contains(".")) {
            return ".bin";
        }
        return originalName.substring(originalName.lastIndexOf('.'));
    }
}
