package com.helpzaim.refund.workflow.service.impl;

import com.helpzaim.refund.common.enums.CaseStatus;
import com.helpzaim.refund.contractanalysis.model.ContractAnalysisResult;
import com.helpzaim.refund.contractanalysis.service.ContractAnalysisService;
import com.helpzaim.refund.documentgeneration.model.GeneratedDocumentArtifact;
import com.helpzaim.refund.documentgeneration.model.DocumentGenerationOptions;
import com.helpzaim.refund.documentgeneration.service.DocumentGenerationService;
import com.helpzaim.refund.insurance.model.InsuranceDetectionResult;
import com.helpzaim.refund.insurance.service.InsuranceDetectionService;
import com.helpzaim.refund.persistence.entity.CaseAnalysisEntity;
import com.helpzaim.refund.persistence.entity.CaseEntity;
import com.helpzaim.refund.persistence.entity.GeneratedDocumentEntity;
import com.helpzaim.refund.persistence.repository.CaseAnalysisRepository;
import com.helpzaim.refund.persistence.repository.CaseRepository;
import com.helpzaim.refund.persistence.repository.GeneratedDocumentRepository;
import com.helpzaim.refund.textextraction.model.ExtractionResult;
import com.helpzaim.refund.textextraction.service.TextExtractionService;
import com.helpzaim.refund.workflow.ml.model.DocumentClassificationResult;
import com.helpzaim.refund.workflow.ml.service.DocumentClassificationService;
import com.helpzaim.refund.workflow.service.CaseWorkflowService;
import org.slf4j.Logger;
import org.slf4j.LoggerFactory;
import org.springframework.scheduling.annotation.Async;
import org.springframework.stereotype.Service;
import org.springframework.transaction.annotation.Transactional;

import java.util.Optional;
import java.util.UUID;

@Service
public class CaseWorkflowServiceImpl implements CaseWorkflowService {

    private static final Logger log = LoggerFactory.getLogger(CaseWorkflowServiceImpl.class);

    private final CaseRepository caseRepository;
    private final CaseAnalysisRepository caseAnalysisRepository;
    private final GeneratedDocumentRepository generatedDocumentRepository;
    private final TextExtractionService textExtractionService;
    private final ContractAnalysisService contractAnalysisService;
    private final InsuranceDetectionService insuranceDetectionService;
    private final DocumentGenerationService documentGenerationService;
    private final DocumentClassificationService documentClassificationService;

    public CaseWorkflowServiceImpl(
            CaseRepository caseRepository,
            CaseAnalysisRepository caseAnalysisRepository,
            GeneratedDocumentRepository generatedDocumentRepository,
            TextExtractionService textExtractionService,
            ContractAnalysisService contractAnalysisService,
            InsuranceDetectionService insuranceDetectionService,
            DocumentGenerationService documentGenerationService,
            DocumentClassificationService documentClassificationService
    ) {
        this.caseRepository = caseRepository;
        this.caseAnalysisRepository = caseAnalysisRepository;
        this.generatedDocumentRepository = generatedDocumentRepository;
        this.textExtractionService = textExtractionService;
        this.contractAnalysisService = contractAnalysisService;
        this.insuranceDetectionService = insuranceDetectionService;
        this.documentGenerationService = documentGenerationService;
        this.documentClassificationService = documentClassificationService;
    }

    @Override
    @Async("workflowExecutor")
    @Transactional
    public void startAsync(UUID caseUuid) {
        Optional<CaseEntity> optional = caseRepository.findByUuid(caseUuid);
        if (optional.isEmpty()) {
            log.warn("Case {} not found for workflow start", caseUuid);
            return;
        }

        CaseEntity caseEntity = optional.get();
        log.info("Workflow started for case {}", caseUuid);

        try {
            caseEntity.setStatus(CaseStatus.EXTRACTING_TEXT);
            caseRepository.save(caseEntity);

            ExtractionResult extractionResult = textExtractionService.extract(caseEntity.getSourceFile());
            caseEntity.setExtractedText(extractionResult.rawText());
            caseEntity.setAnalysisSource(extractionResult.source());
            caseEntity.setOcrPageCount(extractionResult.pageCount());

            DocumentClassificationResult classificationResult = documentClassificationService.classify(
                    extractionResult.normalizedText(),
                    caseEntity.getSourceFile().getMimeType()
            );
            log.info("ML classification hook: caseUuid={}, label={}, confidence={}, engine={}, modelAvailable={}",
                    caseUuid,
                    classificationResult.label(),
                    classificationResult.confidence(),
                    classificationResult.engine(),
                    classificationResult.modelAvailable());

            caseEntity.setStatus(CaseStatus.ANALYZING);
            caseRepository.save(caseEntity);

            ContractAnalysisResult contractAnalysisResult =
                    contractAnalysisService.analyze(extractionResult.normalizedText());
            InsuranceDetectionResult insuranceDetectionResult =
                    insuranceDetectionService.detect(extractionResult.normalizedText(), contractAnalysisResult);

            CaseAnalysisEntity analysisEntity = caseAnalysisRepository.findByCaseEntity(caseEntity)
                    .orElseGet(CaseAnalysisEntity::new);
            analysisEntity.setCaseEntity(caseEntity);
            analysisEntity.setContractNumber(contractAnalysisResult.contractNumber());
            analysisEntity.setContractDate(contractAnalysisResult.contractDate());
            analysisEntity.setCreditAmount(contractAnalysisResult.creditAmount());
            analysisEntity.setInsuranceAmount(insuranceDetectionResult.insuranceAmount() != null
                    ? insuranceDetectionResult.insuranceAmount()
                    : contractAnalysisResult.insuranceAmount());
            analysisEntity.setCompanyName(contractAnalysisResult.companyName());
            analysisEntity.setConfidence(contractAnalysisResult.confidence());
            analysisEntity.setPayloadJson(contractAnalysisResult.payloadJson());
            analysisEntity.setHasInsurance(insuranceDetectionResult.hasInsurance());
            caseAnalysisRepository.save(analysisEntity);

            caseEntity.setStatus(CaseStatus.GENERATING_DOCS);
            caseRepository.save(caseEntity);

            for (GeneratedDocumentArtifact artifact : documentGenerationService.generate(
                    caseEntity,
                    contractAnalysisResult,
                    insuranceDetectionResult,
                    DocumentGenerationOptions.empty()
            )) {
                GeneratedDocumentEntity generatedDocumentEntity = new GeneratedDocumentEntity();
                generatedDocumentEntity.setCaseEntity(caseEntity);
                generatedDocumentEntity.setDocumentType(artifact.type());
                generatedDocumentEntity.setFormat(artifact.format());
                generatedDocumentEntity.setStoragePath(artifact.storagePath());
                generatedDocumentEntity.setChecksum(artifact.checksum());
                generatedDocumentRepository.save(generatedDocumentEntity);
            }

            caseEntity.setStatus(CaseStatus.READY);
            caseRepository.save(caseEntity);
            log.info("Workflow completed for case {}", caseUuid);
        } catch (Exception ex) {
            caseEntity.setStatus(CaseStatus.FAILED);
            caseEntity.setFailureReason(ex.getMessage());
            caseRepository.save(caseEntity);
            log.error("Workflow failed for case {}: {}", caseUuid, ex.getMessage(), ex);
        }
    }
}
