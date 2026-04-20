package com.helpzaim.refund.textextraction.model;

import java.math.BigDecimal;

public record ExtractionFragment(
        int pageNumber,
        int lineIndex,
        String text,
        BigDecimal x,
        BigDecimal y,
        BigDecimal width,
        BigDecimal height,
        BigDecimal confidence
) {
    public String pageRegion() {
        return "p" + pageNumber
                + ":x=" + scale(x)
                + ",y=" + scale(y)
                + ",w=" + scale(width)
                + ",h=" + scale(height);
    }

    private String scale(BigDecimal value) {
        return value == null ? "?" : value.stripTrailingZeros().toPlainString();
    }
}
