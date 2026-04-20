package com.helpzaim.refund.bundleanalysis.service.impl;

import com.fasterxml.jackson.core.type.TypeReference;
import com.fasterxml.jackson.databind.ObjectMapper;
import com.helpzaim.refund.bundleanalysis.model.BundleAmountCandidate;
import com.helpzaim.refund.bundleanalysis.model.BundleAmountType;
import com.helpzaim.refund.bundleanalysis.model.BundleAnalysisResult;
import com.helpzaim.refund.bundleanalysis.model.BundleDocumentInput;
import com.helpzaim.refund.bundleanalysis.model.BundleDocumentType;
import com.helpzaim.refund.bundleanalysis.model.BundleLoanContract;
import com.helpzaim.refund.bundleanalysis.model.BundleMatchedDocument;
import com.helpzaim.refund.bundleanalysis.service.AmountClassifier;
import com.helpzaim.refund.bundleanalysis.service.BundleAnalysisCacheService;
import com.helpzaim.refund.bundleanalysis.service.BundleDocumentClassifier;
import com.helpzaim.refund.bundleanalysis.service.BundleLinkingService;
import com.helpzaim.refund.bundleanalysis.service.DocumentBundleAnalysisService;
import com.helpzaim.refund.bundleanalysis.service.LayoutAndBlockExtractor;
import com.helpzaim.refund.bundleanalysis.service.MonetaryEntityExtractor;
import com.helpzaim.refund.bundleanalysis.service.RefundRulesEngine;
import com.helpzaim.refund.bundleanalysis.service.SafeNumericFieldParser;
import com.helpzaim.refund.common.enums.AnalysisSource;
import com.helpzaim.refund.contractanalysis.model.ContractFieldExtractionResult;
import com.helpzaim.refund.contractanalysis.service.ContractFieldExtractor;
import com.helpzaim.refund.persistence.entity.UploadedFileEntity;
import com.helpzaim.refund.textextraction.model.ExtractionResult;
import com.helpzaim.refund.textextraction.service.TextExtractionService;
import org.springframework.stereotype.Service;

import java.math.BigDecimal;
import java.math.RoundingMode;
import java.time.LocalDate;
import java.time.format.DateTimeFormatter;
import java.util.ArrayList;
import java.util.LinkedHashMap;
import java.util.List;
import java.util.Locale;
import java.util.Map;
import java.util.regex.Matcher;
import java.util.regex.Pattern;

@Service
public class DocumentBundleAnalysisServiceImpl implements DocumentBundleAnalysisService {

    public static final String VERSION = "2026.04.17-java-bundle-v2";

    private static final Pattern CONTRACT_NUMBER_PATTERN = Pattern.compile(
            "(?iu)(?:договор(?:а)?(?:\\s+займа|\\s+кредита)?|№)\\s*(?:№|N|No\\.?|#)?\\s*([\\p{L}\\d\\-/]{4,})"
    );
    private static final Pattern LOAN_AMOUNT_PATTERN = Pattern.compile(
            "(?iu)сумма\\s+(?:предоставляемого\\s+)?(?:займа|кредита)\\s*(?:составляет)?\\s*[:\\-]?\\s*(\\d[\\d\\s]*(?:[.,]\\d{1,2})?)"
    );
    private static final Pattern TOTAL_LOAN_COST_PATTERN = Pattern.compile(
            "(?iu)полная\\s+стоимость\\s+(?:потребительского\\s+)?(?:займа|кредита)[^\\d]{0,40}(\\d[\\d\\s]*(?:[.,]\\d{1,2})?)"
    );
    private static final Pattern FULL_REPAYMENT_PATTERN = Pattern.compile(
            "(?iu)общая\\s+сумма\\s+платежей\\s+заемщика[^\\d]{0,40}(\\d[\\d\\s]*(?:[.,]\\d{1,2})?)"
    );

    private final TextExtractionService textExtractionService;
    private final ContractFieldExtractor contractFieldExtractor;
    private final BundleDocumentClassifier bundleDocumentClassifier;
    private final LayoutAndBlockExtractor layoutAndBlockExtractor;
    private final MonetaryEntityExtractor monetaryEntityExtractor;
    private final AmountClassifier amountClassifier;
    private final BundleLinkingService bundleLinkingService;
    private final RefundRulesEngine refundRulesEngine;
    private final BundleAnalysisCacheService bundleCache;
    private final ObjectMapper objectMapper;

    public DocumentBundleAnalysisServiceImpl(
            TextExtractionService textExtractionService,
            ContractFieldExtractor contractFieldExtractor,
            BundleDocumentClassifier bundleDocumentClassifier,
            LayoutAndBlockExtractor layoutAndBlockExtractor,
            MonetaryEntityExtractor monetaryEntityExtractor,
            AmountClassifier amountClassifier,
            BundleLinkingService bundleLinkingService,
            RefundRulesEngine refundRulesEngine,
            BundleAnalysisCacheService bundleCache,
            ObjectMapper objectMapper
    ) {
        this.textExtractionService = textExtractionService;
        this.contractFieldExtractor = contractFieldExtractor;
        this.bundleDocumentClassifier = bundleDocumentClassifier;
        this.layoutAndBlockExtractor = layoutAndBlockExtractor;
        this.monetaryEntityExtractor = monetaryEntityExtractor;
        this.amountClassifier = amountClassifier;
        this.bundleLinkingService = bundleLinkingService;
        this.refundRulesEngine = refundRulesEngine;
        this.bundleCache = bundleCache;
        this.objectMapper = objectMapper;
    }

    @Override
    public BundleAnalysisResult analyze(List<BundleDocumentInput> documents) {
        if (documents == null || documents.isEmpty()) {
            throw new IllegalArgumentException("Bundle documents are required");
        }

        return bundleCache.getOrCompute(documents, () -> buildBundleAnalysis(documents));
    }

    @Override
    public Map<String, Object> toPayload(BundleAnalysisResult result) {
        Map<String, Object> payload = objectMapper.convertValue(result, new TypeReference<>() {
        });
        payload.put("document_type", "loan_bundle_analysis");
        payload.put("version", result.version());
        payload.put("confidence", result.confidence());
        payload.put("loan_contract_found", result.loanContractFound());
        payload.put("loan_contract_number", result.loanContractNumber());
        payload.put("contract_number", result.loanContractNumber());
        payload.put("services_found", payload.get("servicesFound"));
        payload.put("matched_documents", payload.get("matchedDocuments"));
        payload.put("amount_candidates", payload.get("amountCandidates"));
        payload.put("loan_contracts", payload.get("loanContracts"));
        payload.put("totals", payload.get("totals"));
        payload.put("confidence_level", result.confidenceLevel().wireValue());
        payload.put("manual_review_required", result.manualReviewRequired());
        payload.put("warnings", result.warnings());
        payload.put("explanation", result.explanation());
        List<Map<String, Object>> refundDocuments = result.matchedDocuments().stream()
                .map(document -> {
                    Map<String, Object> item = new LinkedHashMap<>();
                    item.put("type", document.documentType().wireValue());
                    item.put("source_file_name", document.fileName());
                    item.put("role_key", null);
                    item.put("linked", document.linked());
                    item.put("confidence", document.confidence());
                    item.put("separate_services_clause", document.separateServicesClause());
                    return item;
                })
                .toList();
        Map<String, Object> refundAnalysis = new LinkedHashMap<>();
        refundAnalysis.put("document_type", "loan_bundle_analysis");
        refundAnalysis.put("loan_contract_found", result.loanContractFound());
        refundAnalysis.put("loan_contract_number", result.loanContractNumber());
        refundAnalysis.put("documents", refundDocuments);
        refundAnalysis.put("matched_documents", payload.get("matchedDocuments"));
        refundAnalysis.put("amount_candidates", payload.get("amountCandidates"));
        refundAnalysis.put("services_found", result.servicesFound());
        refundAnalysis.put("totals", result.totals());
        refundAnalysis.put("explanation", result.explanation());
        refundAnalysis.put("warnings", result.warnings());
        refundAnalysis.put("confidence_level", result.confidenceLevel().wireValue());
        refundAnalysis.put("manual_review_required", result.manualReviewRequired());
        payload.put("refund_analysis", refundAnalysis);
        payload.put("detectedServices", result.servicesFound().stream().map(service -> Map.of(
                "name", service.name(),
                "type", service.type(),
                "amount", service.amount(),
                "context", service.evidenceText()
        )).toList());
        payload.put("refundAmount", result.totals().strictRefundAmount());
        payload.put("detectedServicesTotalAmount", result.totals().maxPossibleRefundAmount());
        return payload;
    }

    private BundleAnalysisResult buildBundleAnalysis(List<BundleDocumentInput> documents) {
        List<BundleLinkingService.BundleDocumentSnapshot> snapshots = new ArrayList<>();
        List<BundleAmountCandidate> amountCandidates = new ArrayList<>();
        List<String> extractionWarnings = new ArrayList<>();

        StringBuilder rawText = new StringBuilder();
        StringBuilder normalizedText = new StringBuilder();
        int totalPages = 0;
        BigDecimal extractionConfidenceSum = BigDecimal.ZERO;
        boolean anyOcr = false;
        boolean anyPdfText = false;

        for (BundleDocumentInput document : documents) {
            ExtractedDocument extracted = extractDocument(document);
            snapshots.add(extracted.snapshot());
            amountCandidates.addAll(extracted.amountCandidates());
            extractionWarnings.addAll(extracted.warnings());

            rawText.append("=== ").append(document.originalName()).append(" ===\n")
                    .append(extracted.snapshot().rawText()).append("\n\n");
            normalizedText.append("=== ").append(document.originalName()).append(" ===\n")
                    .append(extracted.snapshot().normalizedText()).append("\n\n");
            totalPages += extracted.snapshot().pageCount();
            extractionConfidenceSum = extractionConfidenceSum.add(extracted.snapshot().extractionConfidence());
            anyOcr = anyOcr || extracted.snapshot().ocrUsed();
            anyPdfText = anyPdfText || extracted.snapshot().extractionSource() == AnalysisSource.PDF_TEXT;
        }

        BundleLinkingService.BundleLinkResult linking = bundleLinkingService.resolve(snapshots);
        RefundRulesEngine.RulesResult rules = refundRulesEngine.resolve(amountCandidates, linking.documents());

        List<BundleLoanContract> loanContracts = linking.documents().stream()
                .map(BundleLinkingService.LinkedDocument::document)
                .filter(document -> document.documentType().loanLike())
                .map(document -> new BundleLoanContract(
                        document.fileName(),
                        blankToNull(document.contractNumber()),
                        blankToNull(document.borrowerName()),
                        blankToNull(document.contractDate()),
                        document.loanAmount(),
                        document.totalLoanCostCash(),
                        document.fullRepaymentAmount(),
                        document.separateServicesClause(),
                        document.documentConfidence()
                ))
                .toList();

        List<BundleMatchedDocument> matchedDocuments = linking.documents().stream()
                .map(linkedDocument -> new BundleMatchedDocument(
                        linkedDocument.document().fileName(),
                        linkedDocument.document().documentType(),
                        linkedDocument.linkConfidence(),
                        linkedDocument.document().imageBased(),
                        linkedDocument.document().ocrUsed(),
                        linkedDocument.document().pageCount(),
                        linkedDocument.linked(),
                        linkedDocument.document().separateServicesClause()
                ))
                .toList();

        String loanContractNumber = loanContracts.stream()
                .map(BundleLoanContract::contractNumber)
                .filter(value -> value != null && !value.isBlank())
                .findFirst()
                .orElse(null);

        List<String> explanation = new ArrayList<>(rules.explanation());
        List<String> warnings = new ArrayList<>(rules.warnings());
        if (linking.partialLinking()) {
            warnings.add("Связь части документов с основным договором требует ручной проверки.");
        }
        warnings.addAll(extractionWarnings);
        if (loanContracts.isEmpty()) {
            warnings.add("Основной договор займа не найден или не распознан уверенно.");
        }

        BigDecimal averageExtractionConfidence = snapshots.isEmpty()
                ? BigDecimal.ZERO.setScale(4, RoundingMode.HALF_UP)
                : extractionConfidenceSum.divide(BigDecimal.valueOf(snapshots.size()), 4, RoundingMode.HALF_UP);
        BigDecimal finalConfidence = averageExtractionConfidence
                .add(rules.confidence())
                .divide(BigDecimal.valueOf(2), 4, RoundingMode.HALF_UP);
        AnalysisSource source = anyOcr ? AnalysisSource.OCR : (anyPdfText ? AnalysisSource.PDF_TEXT : AnalysisSource.TIKA);

        return new BundleAnalysisResult(
                VERSION,
                buildBundleId(documents),
                rawText.toString().trim(),
                normalizedText.toString().trim(),
                totalPages,
                averageExtractionConfidence,
                source,
                !loanContracts.isEmpty(),
                loanContractNumber,
                loanContracts,
                matchedDocuments,
                amountCandidates,
                rules.servicesFound(),
                rules.totals(),
                distinct(explanation),
                distinct(warnings),
                rules.confidenceLevel(),
                rules.manualReviewRequired(),
                finalConfidence
        );
    }

    private ExtractedDocument extractDocument(BundleDocumentInput document) {
        UploadedFileEntity uploadedFile = new UploadedFileEntity();
        uploadedFile.setOriginalName(document.originalName());
        uploadedFile.setMimeType(document.mimeType());
        uploadedFile.setStoragePath(document.storagePath());

        ExtractionResult extractionResult = textExtractionService.extract(uploadedFile);
        String normalizedText = extractionResult.normalizedText();
        LayoutAndBlockExtractor.ExtractedLayout structuredLayout = layoutAndBlockExtractor.extractStructured(normalizedText);
        List<String> blocks = structuredLayout.blocks().stream()
                .map(LayoutAndBlockExtractor.ExtractedBlock::text)
                .toList();
        ContractFieldExtractionResult fieldExtraction = contractFieldExtractor.extract(normalizedText);
        BundleDocumentClassifier.ClassifiedBundleDocument classified = bundleDocumentClassifier.classify(
                document.originalName(),
                document.roleKey(),
                normalizedText
        );

        List<String> extractionWarnings = new ArrayList<>();
        Integer loanAmount = extractAmount(LOAN_AMOUNT_PATTERN, normalizedText, document.originalName(), "loan_amount", extractionWarnings);
        Integer totalLoanCost = extractAmount(TOTAL_LOAN_COST_PATTERN, normalizedText, document.originalName(), "total_loan_cost_cash", extractionWarnings);
        Integer fullRepaymentAmount = extractAmount(FULL_REPAYMENT_PATTERN, normalizedText, document.originalName(), "full_repayment_amount", extractionWarnings);

        BundleLinkingService.BundleDocumentSnapshot snapshot = new BundleLinkingService.BundleDocumentSnapshot(
                document.originalName(),
                document.roleKey(),
                classified.type(),
                classified.confidence() == null ? BigDecimal.valueOf(0.40d) : classified.confidence(),
                extractionResult.confidence() == null ? BigDecimal.ZERO.setScale(4, RoundingMode.HALF_UP) : extractionResult.confidence(),
                extractionResult.source(),
                isImageBased(document, extractionResult.source()),
                extractionResult.source() == AnalysisSource.OCR,
                extractionResult.pageCount(),
                extractionResult.rawText(),
                normalizedText,
                blocks,
                firstNonBlank(fieldExtraction.borrowerName(), extractBorrowerName(normalizedText)),
                firstNonBlank(fieldExtraction.contractNumber(), extractContractNumber(normalizedText)),
                formatDate(fieldExtraction.contractDate()),
                firstNonBlank(fieldExtraction.companyName(), extractLenderName(normalizedText)),
                loanAmount,
                totalLoanCost,
                fullRepaymentAmount,
                detectSeparateServicesClause(normalizedText)
        );

        MonetaryEntityExtractor.ExtractionBatchResult extractionBatch = monetaryEntityExtractor.extract(document.originalName(), structuredLayout);
        extractionWarnings.addAll(extractionBatch.warnings());

        List<BundleAmountCandidate> candidates = extractionBatch.amounts().stream()
                .map(extractedAmount -> {
                    String extractionMethod = extractionResult.source() == AnalysisSource.OCR ? "ocr" : "text";
                    AmountClassifier.Classification classification = amountClassifier.classify(
                            snapshot.documentType(),
                            extractedAmount,
                            extractionMethod
                    );

                    return new BundleAmountCandidate(
                            snapshot.fileName() + "-" + extractedAmount.blockId(),
                            extractedAmount.rawText(),
                            extractedAmount.rawValue(),
                            extractedAmount.normalizedValue(),
                            "RUB",
                            extractedAmount.contextText(),
                            extractedAmount.nearbyTextBefore(),
                            extractedAmount.nearbyTextAfter(),
                            extractedAmount.pageNumber(),
                            extractedAmount.blockId(),
                            snapshot.fileName(),
                            snapshot.documentType(),
                            extractionMethod,
                            classification.amountType(),
                            classification.confidence(),
                            classification.refundableCandidate(),
                            classification.exclusionReason(),
                            classification.includeReason(),
                            classification.matchedMarkers(),
                            isDocumentLevelStop(snapshot) ? snapshot.separateServicesClause() : null,
                            abbreviate(extractedAmount.contextText(), 260)
                    );
                })
                .toList();

        return new ExtractedDocument(snapshot, candidates, extractionWarnings);
    }

    private String buildBundleId(List<BundleDocumentInput> documents) {
        return Integer.toHexString(documents.stream()
                .map(document -> (document.originalName() == null ? "" : document.originalName()) + "|" + (document.storagePath() == null ? "" : document.storagePath()))
                .collect(java.util.stream.Collectors.joining("||"))
                .hashCode());
    }

    private String detectSeparateServicesClause(String text) {
        String lower = text.toLowerCase(Locale.ROOT);
        if (lower.matches("(?s).*(?:\\bп\\.?\\s*15\\b|\\b15\\b).{0,900}не\\s+применимо.*")
                || lower.contains("услуги отсутствуют")
                || lower.contains("услуги за отдельную плату не указаны")
                || lower.contains("дополнительные услуги отсутствуют")) {
            return "not_applicable";
        }
        if (lower.contains("договор займа не связан с заключением других договоров")
                || lower.contains("не связан с заключением иных договоров")
                || lower.contains("не связан с заключением других договоров")
                || lower.contains("в том числе страховых")) {
            return "no_related_contracts";
        }
        if (lower.contains("бесплатно") || lower.contains("без взимания платы")) {
            return "free";
        }
        if (lower.contains("дополнительные услуги") || lower.contains("за отдельную плату")) {
            return "present";
        }
        return lower.isBlank() ? "unknown" : "missing";
    }

    private boolean isImageBased(BundleDocumentInput document, AnalysisSource source) {
        String name = document.originalName() == null ? "" : document.originalName().toLowerCase(Locale.ROOT);
        return source == AnalysisSource.OCR || name.endsWith(".jpg") || name.endsWith(".jpeg") || name.endsWith(".png");
    }

    private Integer extractAmount(
            Pattern pattern,
            String text,
            String sourceFileName,
            String fieldName,
            List<String> warnings
    ) {
        Matcher matcher = pattern.matcher(text);
        if (!matcher.find()) {
            return null;
        }
        SafeNumericFieldParser.ParseOutcome parsed = SafeNumericFieldParser.parseMoney(
                matcher.group(0),
                matcher.group(1),
                matcher.group(0),
                sourceFileName,
                null,
                fieldName,
                "bundle_document_header_extraction"
        );
        if (parsed.warning() != null && !parsed.warning().isBlank()) {
            warnings.add(parsed.warning());
        }
        return parsed.normalizedRubles();
    }

    private String extractContractNumber(String text) {
        Matcher matcher = CONTRACT_NUMBER_PATTERN.matcher(text);
        return matcher.find() ? matcher.group(1).trim() : null;
    }

    private String extractBorrowerName(String text) {
        Matcher matcher = Pattern.compile("(?iu)я,\\s*([А-ЯЁA-Z][^,\\n]{6,120})").matcher(text);
        return matcher.find() ? matcher.group(1).trim() : null;
    }

    private String extractLenderName(String text) {
        Matcher matcher = Pattern.compile("(?iu)(ООО|АО|ПАО|МКК|МФК)\\s*[«\"]?([^\"»\\n]{2,140})").matcher(text);
        return matcher.find() ? (matcher.group(1) + " " + matcher.group(2)).trim() : null;
    }

    private String formatDate(LocalDate date) {
        return date == null ? null : date.format(DateTimeFormatter.ISO_LOCAL_DATE);
    }

    private String firstNonBlank(String primary, String fallback) {
        if (primary != null && !primary.isBlank()) {
            return primary.trim();
        }
        if (fallback != null && !fallback.isBlank()) {
            return fallback.trim();
        }
        return null;
    }

    private String blankToNull(String value) {
        return value == null || value.isBlank() ? null : value;
    }

    private String abbreviate(String text, int max) {
        if (text == null) {
            return "";
        }
        return text.length() <= max ? text : text.substring(0, max).trim();
    }

    private boolean isDocumentLevelStop(BundleLinkingService.BundleDocumentSnapshot snapshot) {
        if (!snapshot.documentType().loanLike()) {
            return false;
        }

        return "not_applicable".equals(snapshot.separateServicesClause())
                || "no_related_contracts".equals(snapshot.separateServicesClause())
                || "free".equals(snapshot.separateServicesClause());
    }

    private List<String> distinct(List<String> values) {
        return new ArrayList<>(new java.util.LinkedHashSet<>(values.stream()
                .filter(value -> value != null && !value.isBlank())
                .toList()));
    }

    private record ExtractedDocument(
            BundleLinkingService.BundleDocumentSnapshot snapshot,
            List<BundleAmountCandidate> amountCandidates,
            List<String> warnings
    ) {
    }
}
