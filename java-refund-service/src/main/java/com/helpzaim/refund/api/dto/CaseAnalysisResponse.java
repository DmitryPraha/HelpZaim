package com.helpzaim.refund.api.dto;

import java.math.BigDecimal;
import java.time.LocalDate;
import java.util.UUID;

public record CaseAnalysisResponse(
        UUID caseId,
        String contractNumber,
        LocalDate contractDate,
        BigDecimal creditAmount,
        BigDecimal insuranceAmount,
        String companyName,
        Boolean hasInsurance,
        BigDecimal confidence
) {
}
