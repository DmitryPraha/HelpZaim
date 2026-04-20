package com.helpzaim.refund.contractanalysis.service;

import com.helpzaim.refund.contractanalysis.model.structured.ClaimDocument;

public interface UniversalContractExtractor {
    ClaimDocument extractClaimDocument(String rawText);
}
