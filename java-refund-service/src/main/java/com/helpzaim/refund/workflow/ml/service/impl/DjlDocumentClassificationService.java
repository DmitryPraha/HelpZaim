package com.helpzaim.refund.workflow.ml.service.impl;

import ai.djl.engine.Engine;
import com.helpzaim.refund.workflow.ml.model.DocumentClassificationResult;
import com.helpzaim.refund.workflow.ml.service.DocumentClassificationService;
import org.slf4j.Logger;
import org.slf4j.LoggerFactory;
import org.springframework.stereotype.Service;

@Service
public class DjlDocumentClassificationService implements DocumentClassificationService {

    private static final Logger log = LoggerFactory.getLogger(DjlDocumentClassificationService.class);

    @Override
    public DocumentClassificationResult classify(String normalizedText, String mimeType) {
        String engine = Engine.getDefaultEngineName();
        int textLength = normalizedText == null ? 0 : normalizedText.length();
        log.debug("DJL classification hook invoked: engine={}, mime={}, textLength={}", engine, mimeType, textLength);

        // Hook for future model loading + inference.
        return DocumentClassificationResult.unknown(engine);
    }
}
