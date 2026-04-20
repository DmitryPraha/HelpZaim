package com.helpzaim.refund.api.dto;

import com.helpzaim.refund.common.enums.DocumentFormat;
import com.helpzaim.refund.common.enums.DocumentType;

import java.time.OffsetDateTime;

public record GeneratedDocumentResponse(
        Long id,
        DocumentType documentType,
        DocumentFormat format,
        String storagePath,
        OffsetDateTime createdAt
) {
}
