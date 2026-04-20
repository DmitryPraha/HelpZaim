package com.helpzaim.refund.contractanalysis.model.structured;

public record BorrowerData(
        String fullName,
        String passport,
        String address,
        String email,
        String phone
) {
}
