package com.helpzaim.refund.ingestion.service;

import com.helpzaim.refund.ingestion.model.IngestionResult;
import org.springframework.web.multipart.MultipartFile;

import java.io.IOException;
import java.util.UUID;

public interface FileIngestionService {
    IngestionResult ingest(UUID caseUuid, MultipartFile file) throws IOException;
}
