package com.helpzaim.refund.servicedetection.service;

import com.helpzaim.refund.servicedetection.model.ServiceDetectionResult;

public interface ServiceDetectionEngine {

    ServiceDetectionResult detect(String rawText);
}
