package com.helpzaim.refund.workflow.ml.service;

import com.helpzaim.refund.workflow.ml.model.DocumentClassificationResult;

public interface DocumentClassificationService {
    DocumentClassificationResult classify(String normalizedText, String mimeType);
}
