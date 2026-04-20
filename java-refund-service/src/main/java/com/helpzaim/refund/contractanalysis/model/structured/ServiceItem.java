package com.helpzaim.refund.contractanalysis.model.structured;

import java.math.BigDecimal;

public record ServiceItem(
        String serviceType,
        String serviceName,
        String provider,
        BigDecimal amount,
        String currency
) {
}
