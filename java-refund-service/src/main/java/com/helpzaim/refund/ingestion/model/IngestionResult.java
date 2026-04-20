package com.helpzaim.refund.ingestion.model;

public record IngestionResult(
        Long uploadedFileId,
        String originalName,
        String mimeType,
        long sizeBytes,
        String storagePath,
        String checksum
) {
}
