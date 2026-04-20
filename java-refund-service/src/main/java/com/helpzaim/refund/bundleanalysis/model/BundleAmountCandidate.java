package com.helpzaim.refund.bundleanalysis.model;

import java.math.BigDecimal;
import java.util.List;

public record BundleAmountCandidate(
        String id,
        String rawText,
        String rawValue,
        Integer normalizedValue,
        String currency,
        String contextText,
        String nearbyTextBefore,
        String nearbyTextAfter,
        int pageNumber,
        String blockId,
        String sourceFileName,
        BundleDocumentType sourceDocumentType,
        String extractionMethod,
        BundleAmountType amountType,
        BigDecimal confidence,
        boolean refundableCandidate,
        String exclusionReason,
        String includeReason,
        List<String> matchedMarkers,
        String documentStopReason,
        String evidenceText
) {
}
