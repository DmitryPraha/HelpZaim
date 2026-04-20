package com.helpzaim.refund.insurance.service;

import com.helpzaim.refund.contractanalysis.model.ContractAnalysisResult;
import com.helpzaim.refund.insurance.model.InsuranceDetectionResult;

public interface InsuranceDetectionService {
    InsuranceDetectionResult detect(String text, ContractAnalysisResult analysisResult);
}
