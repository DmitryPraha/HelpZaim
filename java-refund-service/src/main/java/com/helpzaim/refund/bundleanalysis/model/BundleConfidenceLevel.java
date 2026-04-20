package com.helpzaim.refund.bundleanalysis.model;

import com.fasterxml.jackson.annotation.JsonValue;

public enum BundleConfidenceLevel {
    HIGH("high"),
    MEDIUM("medium"),
    LOW("low");

    private final String wireValue;

    BundleConfidenceLevel(String wireValue) {
        this.wireValue = wireValue;
    }

    @JsonValue
    public String wireValue() {
        return wireValue;
    }
}
