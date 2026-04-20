package com.helpzaim.refund.bundleanalysis.model;

import java.math.BigDecimal;

public record BundleMatchedDocument(
        String fileName,
        BundleDocumentType documentType,
        BigDecimal confidence,
        boolean imageBased,
        boolean ocrUsed,
        int pageCount,
        boolean linked,
        String separateServicesClause
) {
}
