package com.helpzaim.refund.bundleanalysis.model;

import com.helpzaim.refund.common.enums.AnalysisSource;

import java.math.BigDecimal;
import java.util.List;

public record BundleAnalysisResult(
        String version,
        String bundleId,
        String rawText,
        String normalizedText,
        int pageCount,
        BigDecimal extractionConfidence,
        AnalysisSource source,
        boolean loanContractFound,
        String loanContractNumber,
        List<BundleLoanContract> loanContracts,
        List<BundleMatchedDocument> matchedDocuments,
        List<BundleAmountCandidate> amountCandidates,
        List<BundleServiceFound> servicesFound,
        BundleTotals totals,
        List<String> explanation,
        List<String> warnings,
        BundleConfidenceLevel confidenceLevel,
        boolean manualReviewRequired,
        BigDecimal confidence
) {
}
