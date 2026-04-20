package com.helpzaim.refund.ingestion.service.impl;

import com.helpzaim.refund.common.config.StorageProperties;
import com.helpzaim.refund.ingestion.model.IngestionResult;
import com.helpzaim.refund.ingestion.service.FileIngestionService;
import org.springframework.stereotype.Service;
import org.springframework.web.multipart.MultipartFile;

import java.io.IOException;
import java.nio.file.Files;
import java.nio.file.Path;
import java.nio.file.Paths;
import java.security.MessageDigest;
import java.security.NoSuchAlgorithmException;
import java.util.HexFormat;
import java.util.UUID;

@Service
public class FileIngestionServiceImpl implements FileIngestionService {

    private final StorageProperties storageProperties;

    public FileIngestionServiceImpl(StorageProperties storageProperties) {
        this.storageProperties = storageProperties;
    }

    @Override
    public IngestionResult ingest(UUID caseUuid, MultipartFile file) throws IOException {
        Path root = Paths.get(storageProperties.getUploadDir()).toAbsolutePath().normalize();
        Files.createDirectories(root);

        String extension = extractExtension(file.getOriginalFilename());
        String storedFileName = caseUuid + (extension.isBlank() ? "" : "." + extension);
        Path destination = root.resolve(storedFileName);

        byte[] bytes = file.getBytes();
        Files.write(destination, bytes);

        return new IngestionResult(
                null,
                file.getOriginalFilename(),
                file.getContentType(),
                file.getSize(),
                destination.toString(),
                sha256(bytes)
        );
    }

    private String extractExtension(String originalFilename) {
        if (originalFilename == null || !originalFilename.contains(".")) {
            return "";
        }
        return originalFilename.substring(originalFilename.lastIndexOf('.') + 1).toLowerCase();
    }

    private String sha256(byte[] bytes) {
        try {
            MessageDigest digest = MessageDigest.getInstance("SHA-256");
            return HexFormat.of().formatHex(digest.digest(bytes));
        } catch (NoSuchAlgorithmException e) {
            throw new IllegalStateException("SHA-256 digest is not available", e);
        }
    }
}
