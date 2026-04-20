package com.helpzaim.refund.contractanalysis.model.structured;

import java.math.BigDecimal;
import java.time.LocalDate;
import java.util.List;

public record ContractData(
        String contractNumber,
        LocalDate contractDate,
        CompanyData lender,
        CompanyData insurer,
        CompanyData agent,
        List<ServiceItem> additionalServices,
        BigDecimal totalChargedAmount
) {
}
