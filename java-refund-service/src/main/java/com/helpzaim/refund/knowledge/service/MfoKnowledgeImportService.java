package com.helpzaim.refund.knowledge.service;

import com.helpzaim.refund.knowledge.model.MfoKnowledgeImportResult;
import org.springframework.web.multipart.MultipartFile;

public interface MfoKnowledgeImportService {
    MfoKnowledgeImportResult importExcel(MultipartFile file);
}
