package com.helpzaim.refund.contractanalysis.model.structured;

import com.helpzaim.refund.common.enums.CompanyType;

public record CompanyData(
        String name,
        String inn,
        String address,
        String domain,
        CompanyType type
) {
}
