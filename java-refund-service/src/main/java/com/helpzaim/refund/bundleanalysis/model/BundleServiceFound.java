package com.helpzaim.refund.bundleanalysis.model;

import java.math.BigDecimal;

public record BundleServiceFound(
        String type,
        String name,
        int amount,
        BundleDocumentType sourceDocumentType,
        String sourceFileName,
        int sourcePage,
        String evidenceText,
        BigDecimal confidence,
        BundleAmountType amountType,
        String includeReason,
        int sourcePriority,
        String semanticKey
) {
}
