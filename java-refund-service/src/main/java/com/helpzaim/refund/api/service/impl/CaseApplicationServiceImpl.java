package com.helpzaim.refund.api.service.impl;

import com.helpzaim.refund.api.dto.CaseAnalysisResponse;
import com.helpzaim.refund.api.dto.CaseResponse;
import com.helpzaim.refund.api.dto.GeneratedDocumentContent;
import com.helpzaim.refund.api.dto.GeneratedDocumentResponse;
import com.helpzaim.refund.api.service.CaseApplicationService;
import com.helpzaim.refund.common.enums.CaseStatus;
import com.helpzaim.refund.common.enums.DocumentFormat;
import com.helpzaim.refund.common.exception.InvalidRequestException;
import com.helpzaim.refund.common.exception.NotFoundException;
import com.helpzaim.refund.contractanalysis.model.ContractAnalysisResult;
import com.helpzaim.refund.documentgeneration.model.DocumentGenerationOptions;
import com.helpzaim.refund.documentgeneration.model.GeneratedDocumentArtifact;
import com.helpzaim.refund.documentgeneration.service.DocumentGenerationService;
import com.helpzaim.refund.ingestion.model.IngestionResult;
import com.helpzaim.refund.ingestion.service.FileIngestionService;
import com.helpzaim.refund.insurance.model.InsuranceDetectionResult;
import com.helpzaim.refund.persistence.entity.CaseAnalysisEntity;
import com.helpzaim.refund.persistence.entity.CaseEntity;
import com.helpzaim.refund.persistence.entity.GeneratedDocumentEntity;
import com.helpzaim.refund.persistence.entity.UploadedFileEntity;
import com.helpzaim.refund.persistence.repository.CaseAnalysisRepository;
import com.helpzaim.refund.persistence.repository.CaseRepository;
import com.helpzaim.refund.persistence.repository.GeneratedDocumentRepository;
import com.helpzaim.refund.persistence.repository.UploadedFileRepository;
import com.helpzaim.refund.workflow.service.CaseWorkflowService;
import org.springframework.stereotype.Service;
import org.springframework.transaction.annotation.Transactional;
import org.springframework.web.multipart.MultipartFile;

import java.io.IOException;
import java.math.BigDecimal;
import java.nio.file.Files;
import java.nio.file.Path;
import java.util.Base64;
import java.util.List;
import java.util.Set;
import java.util.UUID;

@Service
public class CaseApplicationServiceImpl implements CaseApplicationService {

    private static final Set<String> ALLOWED_MIME_TYPES = Set.of(
            "application/pdf",
            "image/png",
            "image/jpeg"
    );

    private final CaseRepository caseRepository;
    private final UploadedFileRepository uploadedFileRepository;
    private final CaseAnalysisRepository caseAnalysisRepository;
    private final GeneratedDocumentRepository generatedDocumentRepository;
    private final FileIngestionService fileIngestionService;
    private final CaseWorkflowService caseWorkflowService;
    private final DocumentGenerationService documentGenerationService;

    public CaseApplicationServiceImpl(
            CaseRepository caseRepository,
            UploadedFileRepository uploadedFileRepository,
            CaseAnalysisRepository caseAnalysisRepository,
            GeneratedDocumentRepository generatedDocumentRepository,
            FileIngestionService fileIngestionService,
            CaseWorkflowService caseWorkflowService,
            DocumentGenerationService documentGenerationService
    ) {
        this.caseRepository = caseRepository;
        this.uploadedFileRepository = uploadedFileRepository;
        this.caseAnalysisRepository = caseAnalysisRepository;
        this.generatedDocumentRepository = generatedDocumentRepository;
        this.fileIngestionService = fileIngestionService;
        this.caseWorkflowService = caseWorkflowService;
        this.documentGenerationService = documentGenerationService;
    }

    @Override
    @Transactional
    public CaseResponse createCase(MultipartFile file) {
        validateFile(file);

        CaseEntity caseEntity = new CaseEntity();
        caseEntity.setUuid(UUID.randomUUID());
        caseEntity.setStatus(CaseStatus.UPLOADED);
        caseEntity = caseRepository.save(caseEntity);

        try {
            IngestionResult ingestionResult = fileIngestionService.ingest(caseEntity.getUuid(), file);
            UploadedFileEntity uploadedFile = new UploadedFileEntity();
            uploadedFile.setOriginalName(ingestionResult.originalName());
            uploadedFile.setMimeType(ingestionResult.mimeType());
            uploadedFile.setSizeBytes(ingestionResult.sizeBytes());
            uploadedFile.setStoragePath(ingestionResult.storagePath());
            uploadedFile.setChecksum(ingestionResult.checksum());
            uploadedFile = uploadedFileRepository.save(uploadedFile);

            caseEntity.setSourceFile(uploadedFile);
            caseRepository.save(caseEntity);
        } catch (IOException e) {
            throw new InvalidRequestException("Failed to store uploaded file: " + e.getMessage());
        }

        caseWorkflowService.startAsync(caseEntity.getUuid());
        return toCaseResponse(caseEntity);
    }

    @Override
    @Transactional(readOnly = true)
    public CaseResponse getCase(UUID caseUuid) {
        return toCaseResponse(getCaseOrThrow(caseUuid));
    }

    @Override
    @Transactional(readOnly = true)
    public CaseAnalysisResponse getAnalysis(UUID caseUuid) {
        CaseEntity caseEntity = getCaseOrThrow(caseUuid);
        CaseAnalysisEntity analysis = caseAnalysisRepository.findByCaseEntity(caseEntity).orElse(null);

        if (analysis == null) {
            return new CaseAnalysisResponse(caseUuid, null, null, null, null, null, null, null);
        }

        return new CaseAnalysisResponse(
                caseUuid,
                analysis.getContractNumber(),
                analysis.getContractDate(),
                analysis.getCreditAmount(),
                analysis.getInsuranceAmount(),
                analysis.getCompanyName(),
                analysis.getHasInsurance(),
                analysis.getConfidence()
        );
    }

    @Override
    @Transactional
    public CaseResponse triggerAnalysis(UUID caseUuid) {
        CaseEntity caseEntity = getCaseOrThrow(caseUuid);
        caseWorkflowService.startAsync(caseUuid);
        return toCaseResponse(caseEntity);
    }

    @Override
    @Transactional
    public List<GeneratedDocumentResponse> generateDocuments(
            UUID caseUuid,
            boolean forceRegenerate,
            String signerName,
            String signaturePngBase64,
            String passportPhotoBase64,
            String contractCopyImageBase64
    ) {
        CaseEntity caseEntity = getCaseOrThrow(caseUuid);
        CaseAnalysisEntity analysisEntity = caseAnalysisRepository.findByCaseEntity(caseEntity)
                .orElseThrow(() -> new InvalidRequestException("Case analysis is not ready yet"));

        if (!forceRegenerate && !generatedDocumentRepository.findAllByCaseEntity(caseEntity).isEmpty()) {
            return listDocuments(caseUuid);
        }

        if (forceRegenerate) {
            generatedDocumentRepository.deleteAllByCaseEntity(caseEntity);
        }

        ContractAnalysisResult contractAnalysisResult = new ContractAnalysisResult(
                analysisEntity.getContractNumber(),
                analysisEntity.getContractDate(),
                analysisEntity.getCreditAmount(),
                analysisEntity.getInsuranceAmount(),
                analysisEntity.getCompanyName(),
                null,
                analysisEntity.getConfidence(),
                analysisEntity.getPayloadJson()
        );

        InsuranceDetectionResult insuranceDetectionResult = new InsuranceDetectionResult(
                Boolean.TRUE.equals(analysisEntity.getHasInsurance()),
                analysisEntity.getInsuranceAmount(),
                analysisEntity.getConfidence() == null ? BigDecimal.ZERO : analysisEntity.getConfidence(),
                List.of()
        );

        DocumentGenerationOptions options = new DocumentGenerationOptions(
                signerName,
                decodeSignature(signaturePngBase64),
                decodeOptionalImage(passportPhotoBase64, "passportPhotoBase64"),
                decodeOptionalImage(contractCopyImageBase64, "contractCopyImageBase64")
        );

        for (GeneratedDocumentArtifact artifact : documentGenerationService.generate(
                caseEntity,
                contractAnalysisResult,
                insuranceDetectionResult,
                options
        )) {
            GeneratedDocumentEntity generatedDocumentEntity = new GeneratedDocumentEntity();
            generatedDocumentEntity.setCaseEntity(caseEntity);
            generatedDocumentEntity.setDocumentType(artifact.type());
            generatedDocumentEntity.setFormat(artifact.format());
            generatedDocumentEntity.setStoragePath(artifact.storagePath());
            generatedDocumentEntity.setChecksum(artifact.checksum());
            generatedDocumentRepository.save(generatedDocumentEntity);
        }

        return listDocuments(caseUuid);
    }

    @Override
    @Transactional(readOnly = true)
    public List<GeneratedDocumentResponse> listDocuments(UUID caseUuid) {
        CaseEntity caseEntity = getCaseOrThrow(caseUuid);
        return generatedDocumentRepository.findAllByCaseEntity(caseEntity).stream()
                .map(doc -> new GeneratedDocumentResponse(
                        doc.getId(),
                        doc.getDocumentType(),
                        doc.getFormat(),
                        doc.getStoragePath(),
                        doc.getCreatedAt()
                ))
                .toList();
    }

    @Override
    @Transactional(readOnly = true)
    public GeneratedDocumentContent getDocumentContent(UUID caseUuid, Long documentId) {
        CaseEntity caseEntity = getCaseOrThrow(caseUuid);
        GeneratedDocumentEntity documentEntity = generatedDocumentRepository.findByIdAndCaseEntity(documentId, caseEntity)
                .orElseThrow(() -> new NotFoundException("Generated document not found: " + documentId));

        Path storagePath = Path.of(documentEntity.getStoragePath()).toAbsolutePath().normalize();
        if (!Files.exists(storagePath)) {
            throw new NotFoundException("Generated file not found: " + storagePath);
        }

        try {
            byte[] content = Files.readAllBytes(storagePath);
            return new GeneratedDocumentContent(
                    storagePath.getFileName().toString(),
                    resolveContentType(documentEntity.getFormat()),
                    content
            );
        } catch (IOException e) {
            throw new InvalidRequestException("Failed to read generated file: " + e.getMessage());
        }
    }

    private CaseEntity getCaseOrThrow(UUID caseUuid) {
        return caseRepository.findByUuid(caseUuid)
                .orElseThrow(() -> new NotFoundException("Case not found: " + caseUuid));
    }

    private void validateFile(MultipartFile file) {
        if (file == null || file.isEmpty()) {
            throw new InvalidRequestException("File is required");
        }
        String mimeType = file.getContentType();
        if (mimeType == null || !ALLOWED_MIME_TYPES.contains(mimeType)) {
            throw new InvalidRequestException("Unsupported file type: " + mimeType);
        }
    }

    private byte[] decodeSignature(String signaturePngBase64) {
        if (signaturePngBase64 == null || signaturePngBase64.isBlank()) {
            return null;
        }
        String payload = signaturePngBase64.trim();
        if (payload.startsWith("data:")) {
            int commaIndex = payload.indexOf(',');
            if (commaIndex < 0) {
                throw new InvalidRequestException("Invalid signature data URL");
            }
            String meta = payload.substring(0, commaIndex).toLowerCase();
            if (!meta.contains("image/png")) {
                throw new InvalidRequestException("Signature must be PNG");
            }
            payload = payload.substring(commaIndex + 1);
        }

        try {
            byte[] decoded = Base64.getDecoder().decode(payload);
            if (decoded.length == 0) {
                throw new InvalidRequestException("Signature payload is empty");
            }
            if (decoded.length > 2_000_000) {
                throw new InvalidRequestException("Signature PNG is too large");
            }
            if (!isPng(decoded)) {
                throw new InvalidRequestException("Signature payload is not valid PNG");
            }
            return decoded;
        } catch (IllegalArgumentException ex) {
            throw new InvalidRequestException("Invalid base64 signature payload");
        }
    }

    private byte[] decodeOptionalImage(String imageBase64, String fieldName) {
        if (imageBase64 == null || imageBase64.isBlank()) {
            return null;
        }

        String payload = imageBase64.trim();
        if (payload.startsWith("data:")) {
            int commaIndex = payload.indexOf(',');
            if (commaIndex < 0) {
                throw new InvalidRequestException("Invalid data URL in " + fieldName);
            }
            String meta = payload.substring(0, commaIndex).toLowerCase();
            if (!meta.contains("image/png") && !meta.contains("image/jpeg") && !meta.contains("image/jpg")) {
                throw new InvalidRequestException(fieldName + " must be PNG or JPEG");
            }
            payload = payload.substring(commaIndex + 1);
        }

        try {
            byte[] decoded = Base64.getDecoder().decode(payload);
            if (decoded.length == 0) {
                throw new InvalidRequestException(fieldName + " payload is empty");
            }
            if (decoded.length > 8_000_000) {
                throw new InvalidRequestException(fieldName + " is too large");
            }
            if (!isPng(decoded) && !isJpeg(decoded)) {
                throw new InvalidRequestException(fieldName + " payload is not valid PNG/JPEG");
            }
            return decoded;
        } catch (IllegalArgumentException ex) {
            throw new InvalidRequestException("Invalid base64 payload for " + fieldName);
        }
    }

    private boolean isPng(byte[] bytes) {
        byte[] signature = new byte[] {(byte) 0x89, 0x50, 0x4E, 0x47, 0x0D, 0x0A, 0x1A, 0x0A};
        if (bytes == null || bytes.length < signature.length) {
            return false;
        }
        for (int i = 0; i < signature.length; i++) {
            if (bytes[i] != signature[i]) {
                return false;
            }
        }
        return true;
    }

    private boolean isJpeg(byte[] bytes) {
        return bytes != null
                && bytes.length >= 4
                && (bytes[0] & 0xFF) == 0xFF
                && (bytes[1] & 0xFF) == 0xD8
                && (bytes[bytes.length - 2] & 0xFF) == 0xFF
                && (bytes[bytes.length - 1] & 0xFF) == 0xD9;
    }

    private String resolveContentType(DocumentFormat format) {
        return format == DocumentFormat.PDF
                ? "application/pdf"
                : "application/vnd.openxmlformats-officedocument.wordprocessingml.document";
    }

    private CaseResponse toCaseResponse(CaseEntity caseEntity) {
        return new CaseResponse(
                caseEntity.getUuid(),
                caseEntity.getStatus(),
                caseEntity.getFailureReason(),
                caseEntity.getCreatedAt(),
                caseEntity.getUpdatedAt()
        );
    }
}
