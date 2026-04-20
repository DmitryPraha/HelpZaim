package com.helpzaim.refund.bundleanalysis.service;

import com.helpzaim.refund.bundleanalysis.model.BundleDocumentType;
import com.helpzaim.refund.common.enums.AnalysisSource;
import org.springframework.stereotype.Service;

import java.math.BigDecimal;
import java.math.RoundingMode;
import java.util.Comparator;
import java.util.List;
import java.util.Locale;
import java.util.Objects;
import java.util.Optional;

@Service
public class BundleLinkingService {

    public BundleLinkResult resolve(List<BundleDocumentSnapshot> documents) {
        Optional<BundleDocumentSnapshot> anchorLoan = documents.stream()
                .filter(document -> document.documentType().loanLike())
                .max(Comparator.comparing(BundleDocumentSnapshot::documentConfidence));

        String anchorBorrower = anchorLoan.map(BundleDocumentSnapshot::borrowerName).orElse(null);
        String anchorContract = normalizeContractRoot(anchorLoan.map(BundleDocumentSnapshot::contractNumber).orElse(null));
        String anchorLender = normalize(anchorLoan.map(BundleDocumentSnapshot::lenderName).orElse(null));

        List<LinkedDocument> linkedDocuments = documents.stream()
                .map(document -> {
                    BigDecimal score = BigDecimal.valueOf(document.documentType().loanLike() ? 0.99d : 0.35d);
                    String normalizedText = normalize(document.normalizedText());

                    if (anchorBorrower != null && normalize(document.borrowerName()).equals(anchorBorrower)) {
                        score = score.add(BigDecimal.valueOf(0.22d));
                    }
                    if (anchorContract != null && normalizeContractRoot(document.contractNumber()).equals(anchorContract)) {
                        score = score.add(BigDecimal.valueOf(0.30d));
                    }
                    if (anchorLender != null && normalize(document.lenderName()).equals(anchorLender)) {
                        score = score.add(BigDecimal.valueOf(0.16d));
                    }
                    if (anchorLender != null && !anchorLender.isBlank()
                            && !document.documentType().loanLike()
                            && normalizedText.contains(anchorLender)) {
                        score = score.add(BigDecimal.valueOf(0.18d));
                    }
                    if (document.documentType() != BundleDocumentType.UNKNOWN && !document.documentType().loanLike()) {
                        score = score.add(BigDecimal.valueOf(0.08d));
                    }
                    if (document.roleKey() != null && !document.roleKey().isBlank()) {
                        score = score.add(BigDecimal.valueOf(0.06d));
                    }
                    if (document.ocrUsed() && document.extractionConfidence().compareTo(BigDecimal.valueOf(0.55d)) < 0) {
                        score = score.subtract(BigDecimal.valueOf(0.14d));
                    }

                    BigDecimal normalizedScore = normalizeScore(score);
                    boolean linked = document.documentType().loanLike()
                            || normalizedScore.compareTo(BigDecimal.valueOf(0.55d).setScale(4, RoundingMode.HALF_UP)) >= 0;

                    return new LinkedDocument(document, linked, normalizedScore);
                })
                .toList();

        boolean partial = linkedDocuments.stream()
                .anyMatch(linkedDocument -> !linkedDocument.document().documentType().loanLike() && !linkedDocument.linked());

        return new BundleLinkResult(linkedDocuments, partial);
    }

    private BigDecimal normalizeScore(BigDecimal score) {
        if (score.compareTo(BigDecimal.ZERO) < 0) {
            return BigDecimal.ZERO.setScale(4, RoundingMode.HALF_UP);
        }
        if (score.compareTo(BigDecimal.valueOf(0.99d)) > 0) {
            return BigDecimal.valueOf(0.99d).setScale(4, RoundingMode.HALF_UP);
        }
        return score.setScale(4, RoundingMode.HALF_UP);
    }

    private String normalize(String value) {
        if (value == null) {
            return "";
        }
        return value.replace('ё', 'е').trim().toLowerCase(Locale.ROOT);
    }

    private String normalizeContractRoot(String value) {
        if (value == null || value.isBlank()) {
            return "";
        }
        String normalized = value.trim().toLowerCase(Locale.ROOT);
        return normalized.replaceFirst("[-_/]\\d{1,4}$", "");
    }

    public record BundleLinkResult(List<LinkedDocument> documents, boolean partialLinking) {
    }

    public record LinkedDocument(BundleDocumentSnapshot document, boolean linked, BigDecimal linkConfidence) {
    }

    public record BundleDocumentSnapshot(
            String fileName,
            String roleKey,
            BundleDocumentType documentType,
            BigDecimal documentConfidence,
            BigDecimal extractionConfidence,
            AnalysisSource extractionSource,
            boolean imageBased,
            boolean ocrUsed,
            int pageCount,
            String rawText,
            String normalizedText,
            List<String> blocks,
            String borrowerName,
            String contractNumber,
            String contractDate,
            String lenderName,
            Integer loanAmount,
            Integer totalLoanCostCash,
            Integer fullRepaymentAmount,
            String separateServicesClause
    ) {
        public String borrowerName() {
            return Objects.requireNonNullElse(borrowerName, "");
        }

        public String contractNumber() {
            return Objects.requireNonNullElse(contractNumber, "");
        }

        public String lenderName() {
            return Objects.requireNonNullElse(lenderName, "");
        }
    }
}
