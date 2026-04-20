package com.helpzaim.refund.bundleanalysis.model;

import com.fasterxml.jackson.annotation.JsonValue;

public enum BundleDocumentType {
    LOAN_CONTRACT("loan_contract"),
    MORTGAGE_CONTRACT("mortgage_contract"),
    CREDIT_CONTRACT("credit_contract"),
    ADDITIONAL_SERVICES_STATEMENT("additional_services_statement"),
    INSURANCE_POLICY("insurance_policy"),
    INSURANCE_APPLICATION("insurance_application"),
    INSURANCE_KID("insurance_kid"),
    INSURANCE_CLAIM("insurance_claim"),
    SOFTWARE_LICENSE("software_license"),
    SERVICE_CERTIFICATE("service_certificate"),
    MEDICAL_SERVICE_APPLICATION("medical_service_application"),
    LEGAL_SERVICE_APPLICATION("legal_service_application"),
    PAYMENT_RECEIPT("payment_receipt"),
    RECEIPT("receipt"),
    CLAIM("claim"),
    REJECTION_FORM("rejection_form"),
    SCREEN_OR_ACCOUNT_SUMMARY("screen_or_account_summary"),
    PERSONAL_DATA_DOC("personal_data_doc"),
    UNKNOWN("unknown");

    private final String wireValue;

    BundleDocumentType(String wireValue) {
        this.wireValue = wireValue;
    }

    @JsonValue
    public String wireValue() {
        return wireValue;
    }

    public boolean loanLike() {
        return switch (this) {
            case LOAN_CONTRACT, MORTGAGE_CONTRACT, CREDIT_CONTRACT -> true;
            default -> false;
        };
    }

    public boolean trustedServiceDocument() {
        return switch (this) {
            case ADDITIONAL_SERVICES_STATEMENT,
                    INSURANCE_POLICY,
                    INSURANCE_APPLICATION,
                    INSURANCE_KID,
                    SOFTWARE_LICENSE,
                    SERVICE_CERTIFICATE,
                    MEDICAL_SERVICE_APPLICATION,
                    LEGAL_SERVICE_APPLICATION,
                    PAYMENT_RECEIPT,
                    RECEIPT,
                    CLAIM,
                    REJECTION_FORM,
                    SCREEN_OR_ACCOUNT_SUMMARY,
                    INSURANCE_CLAIM -> true;
            default -> false;
        };
    }

    public boolean primaryPriceSource() {
        return this == ADDITIONAL_SERVICES_STATEMENT;
    }
}
