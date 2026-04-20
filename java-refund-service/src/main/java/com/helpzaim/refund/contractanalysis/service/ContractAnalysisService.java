package com.helpzaim.refund.contractanalysis.service;

import com.helpzaim.refund.contractanalysis.model.ContractAnalysisResult;

public interface ContractAnalysisService {
    ContractAnalysisResult analyze(String text);
}
