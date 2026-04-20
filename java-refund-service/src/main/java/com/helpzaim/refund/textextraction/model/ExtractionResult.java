package com.helpzaim.refund.textextraction.model;

import com.helpzaim.refund.common.enums.AnalysisSource;

import java.math.BigDecimal;
import java.util.List;

public record ExtractionResult(
        String rawText,
        String normalizedText,
        int pageCount,
        BigDecimal confidence,
        AnalysisSource source,
        List<ExtractionFragment> fragments
) {
    public ExtractionResult(
            String rawText,
            String normalizedText,
            int pageCount,
            BigDecimal confidence,
            AnalysisSource source
    ) {
        this(rawText, normalizedText, pageCount, confidence, source, List.of());
    }
}
