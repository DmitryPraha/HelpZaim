package com.helpzaim.refund.knowledge.model;

import java.util.List;

public record MfoKnowledgeImportResult(
        String sourceFile,
        int processedRows,
        int importedRows,
        int skippedRows,
        int statisticsUpdated,
        List<String> affectedDomains
) {
}
