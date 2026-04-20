package com.helpzaim.refund.documentgeneration.service;

import com.helpzaim.refund.contractanalysis.model.ContractAnalysisResult;
import com.helpzaim.refund.documentgeneration.model.GeneratedDocumentArtifact;
import com.helpzaim.refund.documentgeneration.model.DocumentGenerationOptions;
import com.helpzaim.refund.insurance.model.InsuranceDetectionResult;
import com.helpzaim.refund.persistence.entity.CaseEntity;

import java.util.List;

public interface DocumentGenerationService {
    List<GeneratedDocumentArtifact> generate(
            CaseEntity caseEntity,
            ContractAnalysisResult contractAnalysisResult,
            InsuranceDetectionResult insuranceDetectionResult,
            DocumentGenerationOptions options
    );
}
