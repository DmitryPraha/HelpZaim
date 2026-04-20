package com.helpzaim.refund.contractanalysis.model.structured;

import com.fasterxml.jackson.annotation.JsonProperty;

import java.util.List;

public record ClaimDocument(
        CompanyData recipient,
        BorrowerData applicant,
        ContractData contract,
        List<String> legalBasis,
        String claimText,
        List<String> attachments,
        @JsonProperty("cooling_period_days_left") Integer coolingPeriodDaysLeft,
        @JsonProperty("cooling_period_valid") boolean coolingPeriodValid
) {
}
