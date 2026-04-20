package com.helpzaim.refund.bundleanalysis.model;

public record BundleTotals(
        int strictRefundAmount,
        int maxPossibleRefundAmount
) {
}
