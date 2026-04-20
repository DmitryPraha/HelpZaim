package com.helpzaim.refund.bundleanalysis.model;

public record BundleDocumentInput(
        String storagePath,
        String originalName,
        String mimeType,
        String roleKey,
        String roleLabel
) {
}
