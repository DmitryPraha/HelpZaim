package com.helpzaim.refund.bundleanalysis.model;

import com.fasterxml.jackson.annotation.JsonValue;

public enum BundleAmountType {
    LOAN_AMOUNT("loan_amount", false),
    CREDIT_LIMIT("credit_limit", false),
    PSK_CASH_AMOUNT("psk_cash_amount", false),
    INTEREST_RATE_PERCENT("interest_rate_percent", false),
    PAYMENT_SCHEDULE_TOTAL("payment_schedule_total", false),
    PAYMENT_AMOUNT("payment_amount", false),
    PRINCIPAL_COMPONENT("principal_component", false),
    INTEREST_COMPONENT("interest_component", false),
    INSURANCE_SUM("insurance_sum", false),
    INSURANCE_PREMIUM("insurance_premium", false),
    SERVICE_PRICE("service_price", true),
    LICENSE_PRICE("license_price", true),
    TARIFF_PRICE("tariff_price", true),
    TOKEN_COUNT("token_count", false),
    REFUND_WINDOW_DAYS("refund_window_days", false),
    UNKNOWN_AMOUNT("unknown_amount", false),
    LOAN_PRINCIPAL("loan_principal", false),
    TOTAL_LOAN_COST_CASH("total_loan_cost_cash", false),
    FULL_REPAYMENT_AMOUNT("full_repayment_amount", false),
    SCHEDULE_PAYMENT_AMOUNT("schedule_payment_amount", false),
    MONTHLY_PAYMENT("monthly_payment", false),
    INTEREST("interest", false),
    INSURANCE_FEE("insurance_fee", true),
    SOFTWARE_FEE("software_fee", true),
    MEDICAL_SERVICE_FEE("medical_service_fee", true),
    LEGAL_SERVICE_FEE("legal_service_fee", true),
    CREDIT_SCORE_FEE("credit_score_fee", true),
    SERVICE_FEE("service_fee", true),
    UNKNOWN_REFUNDABLE_FEE("unknown_refundable_fee", true),
    UNKNOWN_NON_REFUNDABLE_AMOUNT("unknown_non_refundable_amount", false),
    PENALTY("penalty", false);

    private final String wireValue;
    private final boolean refundable;

    BundleAmountType(String wireValue, boolean refundable) {
        this.wireValue = wireValue;
        this.refundable = refundable;
    }

    @JsonValue
    public String wireValue() {
        return wireValue;
    }

    public boolean refundable() {
        return refundable;
    }

    public boolean hardNegative() {
        return switch (this) {
            case LOAN_AMOUNT,
                    CREDIT_LIMIT,
                    PSK_CASH_AMOUNT,
                    INTEREST_RATE_PERCENT,
                    PAYMENT_SCHEDULE_TOTAL,
                    PAYMENT_AMOUNT,
                    PRINCIPAL_COMPONENT,
                    INTEREST_COMPONENT,
                    INSURANCE_SUM,
                    INSURANCE_PREMIUM,
                    TOKEN_COUNT,
                    REFUND_WINDOW_DAYS,
                    UNKNOWN_AMOUNT,
                    LOAN_PRINCIPAL,
                    TOTAL_LOAN_COST_CASH,
                    FULL_REPAYMENT_AMOUNT,
                    SCHEDULE_PAYMENT_AMOUNT,
                    MONTHLY_PAYMENT,
                    INTEREST,
                    UNKNOWN_NON_REFUNDABLE_AMOUNT,
                    PENALTY -> true;
            default -> false;
        };
    }
}
