package com.helpzaim.refund.api.dto;

import com.helpzaim.refund.common.enums.CaseStatus;

import java.time.OffsetDateTime;
import java.util.UUID;

public record CaseResponse(
        UUID caseId,
        CaseStatus status,
        String failureReason,
        OffsetDateTime createdAt,
        OffsetDateTime updatedAt
) {
}
