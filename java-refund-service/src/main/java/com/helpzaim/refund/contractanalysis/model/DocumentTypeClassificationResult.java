package com.helpzaim.refund.contractanalysis.model;

import java.math.BigDecimal;
import java.util.List;
import java.util.Map;

public record DocumentTypeClassificationResult(
        ContractDocumentType documentType,
        BigDecimal confidence,
        List<String> matchedKeywords,
        Map<ContractDocumentType, BigDecimal> scoreByType
) {
}
