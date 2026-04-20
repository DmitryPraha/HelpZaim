package com.helpzaim.refund.servicedetection.model;

import java.math.BigDecimal;

public record DetectedService(
        String name,
        String type,
        BigDecimal amount,
        String context,
        int position,
        ServiceConsentStatus consentStatus
) {
}
