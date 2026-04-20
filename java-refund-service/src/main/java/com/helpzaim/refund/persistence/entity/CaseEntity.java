package com.helpzaim.refund.persistence.entity;

import com.helpzaim.refund.common.enums.AnalysisSource;
import com.helpzaim.refund.common.enums.CaseStatus;
import jakarta.persistence.CascadeType;
import jakarta.persistence.Column;
import jakarta.persistence.Entity;
import jakarta.persistence.EnumType;
import jakarta.persistence.Enumerated;
import jakarta.persistence.FetchType;
import jakarta.persistence.GeneratedValue;
import jakarta.persistence.GenerationType;
import jakarta.persistence.Id;
import jakarta.persistence.JoinColumn;
import jakarta.persistence.Lob;
import jakarta.persistence.OneToMany;
import jakarta.persistence.OneToOne;
import jakarta.persistence.Table;

import java.util.ArrayList;
import java.util.List;
import java.util.UUID;

@Entity
@Table(name = "cases")
public class CaseEntity extends BaseAuditableEntity {

    @Id
    @GeneratedValue(strategy = GenerationType.IDENTITY)
    private Long id;

    @Column(name = "uuid", nullable = false, unique = true)
    private UUID uuid;

    @Enumerated(EnumType.STRING)
    @Column(name = "status", nullable = false, length = 32)
    private CaseStatus status;

    @OneToOne(fetch = FetchType.LAZY)
    @JoinColumn(name = "source_file_id")
    private UploadedFileEntity sourceFile;

    @Lob
    @Column(name = "extracted_text")
    private String extractedText;

    @Enumerated(EnumType.STRING)
    @Column(name = "analysis_source", length = 32)
    private AnalysisSource analysisSource;

    @Column(name = "ocr_page_count")
    private Integer ocrPageCount;

    @Column(name = "failure_reason", length = 2048)
    private String failureReason;

    @OneToOne(mappedBy = "caseEntity", fetch = FetchType.LAZY, cascade = CascadeType.ALL)
    private CaseAnalysisEntity analysis;

    @OneToMany(mappedBy = "caseEntity", fetch = FetchType.LAZY, cascade = CascadeType.ALL)
    private List<GeneratedDocumentEntity> generatedDocuments = new ArrayList<>();

    @OneToMany(mappedBy = "caseEntity", fetch = FetchType.LAZY, cascade = CascadeType.ALL)
    private List<CaseEventEntity> events = new ArrayList<>();

    public Long getId() {
        return id;
    }

    public void setId(Long id) {
        this.id = id;
    }

    public UUID getUuid() {
        return uuid;
    }

    public void setUuid(UUID uuid) {
        this.uuid = uuid;
    }

    public CaseStatus getStatus() {
        return status;
    }

    public void setStatus(CaseStatus status) {
        this.status = status;
    }

    public UploadedFileEntity getSourceFile() {
        return sourceFile;
    }

    public void setSourceFile(UploadedFileEntity sourceFile) {
        this.sourceFile = sourceFile;
    }

    public String getExtractedText() {
        return extractedText;
    }

    public void setExtractedText(String extractedText) {
        this.extractedText = extractedText;
    }

    public AnalysisSource getAnalysisSource() {
        return analysisSource;
    }

    public void setAnalysisSource(AnalysisSource analysisSource) {
        this.analysisSource = analysisSource;
    }

    public Integer getOcrPageCount() {
        return ocrPageCount;
    }

    public void setOcrPageCount(Integer ocrPageCount) {
        this.ocrPageCount = ocrPageCount;
    }

    public String getFailureReason() {
        return failureReason;
    }

    public void setFailureReason(String failureReason) {
        this.failureReason = failureReason;
    }

    public CaseAnalysisEntity getAnalysis() {
        return analysis;
    }

    public void setAnalysis(CaseAnalysisEntity analysis) {
        this.analysis = analysis;
    }

    public List<GeneratedDocumentEntity> getGeneratedDocuments() {
        return generatedDocuments;
    }

    public void setGeneratedDocuments(List<GeneratedDocumentEntity> generatedDocuments) {
        this.generatedDocuments = generatedDocuments;
    }

    public List<CaseEventEntity> getEvents() {
        return events;
    }

    public void setEvents(List<CaseEventEntity> events) {
        this.events = events;
    }
}
