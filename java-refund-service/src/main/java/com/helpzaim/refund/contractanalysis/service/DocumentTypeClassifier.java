package com.helpzaim.refund.contractanalysis.service;

import com.helpzaim.refund.contractanalysis.model.DocumentTypeClassificationResult;

public interface DocumentTypeClassifier {

    DocumentTypeClassificationResult classify(String text);
}
