package com.helpzaim.refund.documentgeneration.service;

import com.helpzaim.refund.contractanalysis.model.structured.ClaimDocument;
import com.helpzaim.refund.documentgeneration.model.GeneratedClaimArtifact;

import java.nio.file.Path;

public interface ClaimTemplateDocumentService {
    GeneratedClaimArtifact generateClaim(ClaimDocument claimDocument, Path outputDir);
}
