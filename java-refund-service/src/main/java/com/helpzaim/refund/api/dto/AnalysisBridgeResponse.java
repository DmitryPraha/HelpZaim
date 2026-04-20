package com.helpzaim.refund.api.dto;

import com.helpzaim.refund.common.enums.AnalysisSource;

import java.math.BigDecimal;
import java.util.Map;

public record AnalysisBridgeResponse(
        String rawText,
        String normalizedText,
        int pageCount,
        BigDecimal extractionConfidence,
        AnalysisSource source,
        Map<String, Object> analysisPayload,
        String analysisVersion,
        BigDecimal analysisConfidence
) {
}
