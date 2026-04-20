package com.helpzaim.refund.workflow.ml.model;

import java.math.BigDecimal;

public record DocumentClassificationResult(
        String label,
        BigDecimal confidence,
        String engine,
        boolean modelAvailable
) {
    public static DocumentClassificationResult unknown(String engine) {
        return new DocumentClassificationResult("unknown", BigDecimal.ZERO, engine, false);
    }
}
