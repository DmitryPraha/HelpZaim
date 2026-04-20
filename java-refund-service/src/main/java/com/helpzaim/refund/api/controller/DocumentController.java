package com.helpzaim.refund.api.controller;

import com.helpzaim.refund.api.dto.GeneratedDocumentContent;
import com.helpzaim.refund.api.dto.GenerateDocumentsRequest;
import com.helpzaim.refund.api.dto.GeneratedDocumentResponse;
import com.helpzaim.refund.api.service.CaseApplicationService;
import org.springframework.core.io.ByteArrayResource;
import org.springframework.http.ContentDisposition;
import org.springframework.http.HttpHeaders;
import org.springframework.http.MediaType;
import org.springframework.http.ResponseEntity;
import org.springframework.web.bind.annotation.GetMapping;
import org.springframework.web.bind.annotation.PathVariable;
import org.springframework.web.bind.annotation.PostMapping;
import org.springframework.web.bind.annotation.RequestBody;
import org.springframework.web.bind.annotation.RequestMapping;
import org.springframework.web.bind.annotation.RestController;

import java.util.List;
import java.util.UUID;

@RestController
@RequestMapping("/api/v1/cases/{caseId}/documents")
public class DocumentController {

    private final CaseApplicationService caseApplicationService;

    public DocumentController(CaseApplicationService caseApplicationService) {
        this.caseApplicationService = caseApplicationService;
    }

    @PostMapping("/generate")
    public List<GeneratedDocumentResponse> generateDocuments(
            @PathVariable UUID caseId,
            @RequestBody(required = false) GenerateDocumentsRequest request
    ) {
        boolean forceRegenerate = request != null && request.forceRegenerate();
        String signerName = request == null ? null : request.signerName();
        String signaturePngBase64 = request == null ? null : request.signaturePngBase64();
        String passportPhotoBase64 = request == null ? null : request.passportPhotoBase64();
        String contractCopyImageBase64 = request == null ? null : request.contractCopyImageBase64();
        return caseApplicationService.generateDocuments(
                caseId,
                forceRegenerate,
                signerName,
                signaturePngBase64,
                passportPhotoBase64,
                contractCopyImageBase64
        );
    }

    @GetMapping
    public List<GeneratedDocumentResponse> listDocuments(@PathVariable UUID caseId) {
        return caseApplicationService.listDocuments(caseId);
    }

    @GetMapping("/{documentId}/download")
    public ResponseEntity<ByteArrayResource> downloadDocument(
            @PathVariable UUID caseId,
            @PathVariable Long documentId
    ) {
        GeneratedDocumentContent content = caseApplicationService.getDocumentContent(caseId, documentId);
        MediaType mediaType = MediaType.parseMediaType(content.contentType());
        ByteArrayResource resource = new ByteArrayResource(content.content());

        return ResponseEntity.ok()
                .contentType(mediaType)
                .contentLength(content.content().length)
                .header(
                        HttpHeaders.CONTENT_DISPOSITION,
                        ContentDisposition.attachment()
                                .filename(content.fileName())
                                .build()
                                .toString()
                )
                .body(resource);
    }
}
