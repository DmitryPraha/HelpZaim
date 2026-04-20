package com.helpzaim.refund.servicedetection.service;

import java.util.List;
import java.util.Map;

public interface ServicePatternRepository {

    Map<String, List<String>> patternsByType();

    List<ServicePattern> flattenedPatterns();

    record ServicePattern(String type, String phrase) {
    }
}
