package com.helpzaim.refund.textextraction.service;

import com.helpzaim.refund.textextraction.model.ExtractionResult;
import com.helpzaim.refund.persistence.entity.UploadedFileEntity;

public interface TextExtractionService {
    ExtractionResult extract(UploadedFileEntity uploadedFile);
}
