package com.helpzaim.refund.api.service;

import com.helpzaim.refund.api.dto.CaseAnalysisResponse;
import com.helpzaim.refund.api.dto.CaseResponse;
import com.helpzaim.refund.api.dto.GeneratedDocumentContent;
import com.helpzaim.refund.api.dto.GeneratedDocumentResponse;
import org.springframework.web.multipart.MultipartFile;

import java.util.List;
import java.util.UUID;

public interface CaseApplicationService {
    CaseResponse createCase(MultipartFile file);

    CaseResponse getCase(UUID caseUuid);

    CaseAnalysisResponse getAnalysis(UUID caseUuid);

    CaseResponse triggerAnalysis(UUID caseUuid);

    List<GeneratedDocumentResponse> generateDocuments(
            UUID caseUuid,
            boolean forceRegenerate,
            String signerName,
            String signaturePngBase64,
            String passportPhotoBase64,
            String contractCopyImageBase64
    );

    List<GeneratedDocumentResponse> listDocuments(UUID caseUuid);

    GeneratedDocumentContent getDocumentContent(UUID caseUuid, Long documentId);
}
