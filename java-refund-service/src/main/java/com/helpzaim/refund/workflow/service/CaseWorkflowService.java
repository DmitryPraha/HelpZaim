package com.helpzaim.refund.workflow.service;

import java.util.UUID;

public interface CaseWorkflowService {
    void startAsync(UUID caseUuid);
}
