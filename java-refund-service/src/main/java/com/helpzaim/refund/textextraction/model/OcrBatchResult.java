package com.helpzaim.refund.textextraction.model;

import java.math.BigDecimal;
import java.util.List;

public record OcrBatchResult(
        String rawText,
        String normalizedText,
        int pageCount,
        BigDecimal confidence,
        List<ExtractionFragment> fragments
) {
    public OcrBatchResult(
            String rawText,
            String normalizedText,
            int pageCount,
            BigDecimal confidence
    ) {
        this(rawText, normalizedText, pageCount, confidence, List.of());
    }
}
