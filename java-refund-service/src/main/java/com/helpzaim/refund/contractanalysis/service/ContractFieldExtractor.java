package com.helpzaim.refund.contractanalysis.service;

import com.helpzaim.refund.contractanalysis.model.ContractFieldExtractionResult;

public interface ContractFieldExtractor {

    ContractFieldExtractionResult extract(String text);
}
