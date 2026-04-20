package com.helpzaim.refund.api.controller;

import com.helpzaim.refund.api.dto.CaseAnalysisResponse;
import com.helpzaim.refund.api.dto.CaseResponse;
import com.helpzaim.refund.api.service.CaseApplicationService;
import jakarta.validation.constraints.NotNull;
import org.springframework.http.HttpStatus;
import org.springframework.http.MediaType;
import org.springframework.web.bind.annotation.GetMapping;
import org.springframework.web.bind.annotation.PathVariable;
import org.springframework.web.bind.annotation.PostMapping;
import org.springframework.web.bind.annotation.RequestMapping;
import org.springframework.web.bind.annotation.RequestPart;
import org.springframework.web.bind.annotation.ResponseStatus;
import org.springframework.web.bind.annotation.RestController;
import org.springframework.web.multipart.MultipartFile;

import java.util.UUID;

@RestController
@RequestMapping("/api/v1/cases")
public class CaseController {

    private final CaseApplicationService caseApplicationService;

    public CaseController(CaseApplicationService caseApplicationService) {
        this.caseApplicationService = caseApplicationService;
    }

    @PostMapping(consumes = MediaType.MULTIPART_FORM_DATA_VALUE)
    @ResponseStatus(HttpStatus.CREATED)
    public CaseResponse createCase(@RequestPart("file") @NotNull MultipartFile file) {
        return caseApplicationService.createCase(file);
    }

    @GetMapping("/{caseId}")
    public CaseResponse getCase(@PathVariable UUID caseId) {
        return caseApplicationService.getCase(caseId);
    }

    @GetMapping("/{caseId}/analysis")
    public CaseAnalysisResponse getAnalysis(@PathVariable UUID caseId) {
        return caseApplicationService.getAnalysis(caseId);
    }

    @PostMapping("/{caseId}/analyze")
    public CaseResponse triggerAnalysis(@PathVariable UUID caseId) {
        return caseApplicationService.triggerAnalysis(caseId);
    }
}
