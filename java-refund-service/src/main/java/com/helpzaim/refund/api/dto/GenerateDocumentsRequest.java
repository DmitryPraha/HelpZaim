package com.helpzaim.refund.api.dto;

public record GenerateDocumentsRequest(
        boolean forceRegenerate,
        String signerName,
        String signaturePngBase64,
        String passportPhotoBase64,
        String contractCopyImageBase64
) {
}
