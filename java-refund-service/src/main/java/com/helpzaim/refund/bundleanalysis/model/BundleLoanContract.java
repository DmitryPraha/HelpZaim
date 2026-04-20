package com.helpzaim.refund.bundleanalysis.model;

import java.math.BigDecimal;

public record BundleLoanContract(
        String fileName,
        String contractNumber,
        String borrowerName,
        String contractDate,
        Integer loanAmount,
        Integer totalLoanCostCash,
        Integer fullRepaymentAmount,
        String separateServicesClause,
        BigDecimal confidence
) {
}
