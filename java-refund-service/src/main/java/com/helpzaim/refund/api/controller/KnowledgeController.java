package com.helpzaim.refund.api.controller;

import com.helpzaim.refund.knowledge.model.MfoKnowledgeImportResult;
import com.helpzaim.refund.knowledge.service.MfoKnowledgeImportService;
import jakarta.validation.constraints.NotNull;
import org.springframework.http.MediaType;
import org.springframework.web.bind.annotation.PostMapping;
import org.springframework.web.bind.annotation.RequestMapping;
import org.springframework.web.bind.annotation.RequestPart;
import org.springframework.web.bind.annotation.RestController;
import org.springframework.web.multipart.MultipartFile;

@RestController
@RequestMapping("/api/v1/knowledge/mfo")
public class KnowledgeController {

    private final MfoKnowledgeImportService mfoKnowledgeImportService;

    public KnowledgeController(MfoKnowledgeImportService mfoKnowledgeImportService) {
        this.mfoKnowledgeImportService = mfoKnowledgeImportService;
    }

    @PostMapping(value = "/import", consumes = MediaType.MULTIPART_FORM_DATA_VALUE)
    public MfoKnowledgeImportResult importMfoKnowledge(@RequestPart("file") @NotNull MultipartFile file) {
        return mfoKnowledgeImportService.importExcel(file);
    }
}
