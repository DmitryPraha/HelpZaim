package com.helpzaim.refund.servicedetection.model;

import java.math.BigDecimal;
import java.util.List;

public record ServiceDetectionResult(
        List<DetectedService> services,
        BigDecimal totalAmount,
        BigDecimal confidence,
        List<String> contextSignals
) {
}
