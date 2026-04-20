package com.helpzaim.refund.documentgeneration.model;

import com.helpzaim.refund.common.enums.DocumentFormat;
import com.helpzaim.refund.common.enums.DocumentType;

public record GeneratedDocumentArtifact(
        DocumentType type,
        DocumentFormat format,
        String storagePath,
        String checksum
) {
}
