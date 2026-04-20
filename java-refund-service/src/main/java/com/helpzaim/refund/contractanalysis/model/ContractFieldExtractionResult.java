package com.helpzaim.refund.contractanalysis.model;

import java.math.BigDecimal;
import java.time.LocalDate;
import java.util.Map;

public record ContractFieldExtractionResult(
        String contractNumber,
        LocalDate contractDate,
        String companyName,
        String companyInn,
        String companyOgrn,
        String borrowerName,
        String passportSeries,
        String passportNumber,
        String phone,
        String email,
        Map<String, BigDecimal> fieldConfidence
) {
}
