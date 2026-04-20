package com.helpzaim.refund.contractanalysis.model;

import java.math.BigDecimal;
import java.time.LocalDate;
import java.util.Map;

public record ContractAnalysisResult(
        String contractNumber,
        LocalDate contractDate,
        BigDecimal creditAmount,
        BigDecimal insuranceAmount,
        String companyName,
        Map<String, BigDecimal> fieldConfidence,
        BigDecimal confidence,
        String payloadJson
) {
}
