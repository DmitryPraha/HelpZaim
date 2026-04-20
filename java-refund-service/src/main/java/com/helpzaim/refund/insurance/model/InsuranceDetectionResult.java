package com.helpzaim.refund.insurance.model;

import java.math.BigDecimal;
import java.util.List;

public record InsuranceDetectionResult(
        boolean hasInsurance,
        BigDecimal insuranceAmount,
        BigDecimal confidence,
        List<String> detectedKeywords
) {
}
