package com.helpzaim.refund.api.dto;

import com.helpzaim.refund.common.enums.AnalysisSource;

import java.math.BigDecimal;

public record ExtractionResponse(
        String rawText,
        String normalizedText,
        Integer pageCount,
        BigDecimal confidence,
        AnalysisSource source
) {
}
