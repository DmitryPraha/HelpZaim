package com.helpzaim.refund.servicedetection.service.impl;

import com.fasterxml.jackson.core.type.TypeReference;
import com.fasterxml.jackson.databind.ObjectMapper;
import com.helpzaim.refund.servicedetection.service.ServicePatternRepository;
import org.slf4j.Logger;
import org.slf4j.LoggerFactory;
import org.springframework.stereotype.Component;

import java.io.IOException;
import java.io.InputStream;
import java.util.ArrayList;
import java.util.Collections;
import java.util.LinkedHashMap;
import java.util.LinkedHashSet;
import java.util.List;
import java.util.Locale;
import java.util.Map;

@Component
public class ServicePatternRepositoryImpl implements ServicePatternRepository {

    private static final Logger log = LoggerFactory.getLogger(ServicePatternRepositoryImpl.class);
    private static final String KNOWLEDGE_RESOURCE = "knowledge/service_patterns.json";

    private final Map<String, List<String>> patternsByType;
    private final List<ServicePattern> flattenedPatterns;

    public ServicePatternRepositoryImpl(ObjectMapper objectMapper) {
        this.patternsByType = Collections.unmodifiableMap(loadPatterns(objectMapper));
        this.flattenedPatterns = Collections.unmodifiableList(flatten(this.patternsByType));
        log.info("Service pattern repository loaded: types={}, phrases={}",
                this.patternsByType.size(), this.flattenedPatterns.size());
    }

    @Override
    public Map<String, List<String>> patternsByType() {
        return patternsByType;
    }

    @Override
    public List<ServicePattern> flattenedPatterns() {
        return flattenedPatterns;
    }

    private Map<String, List<String>> loadPatterns(ObjectMapper objectMapper) {
        try (InputStream inputStream = Thread.currentThread()
                .getContextClassLoader()
                .getResourceAsStream(KNOWLEDGE_RESOURCE)) {
            if (inputStream == null) {
                throw new IllegalStateException("Knowledge file not found on classpath: " + KNOWLEDGE_RESOURCE);
            }

            Map<String, List<String>> raw = objectMapper.readValue(
                    inputStream,
                    new TypeReference<>() {
                    }
            );
            return sanitize(raw);
        } catch (IOException ex) {
            throw new IllegalStateException("Cannot read service patterns: " + KNOWLEDGE_RESOURCE, ex);
        }
    }

    private Map<String, List<String>> sanitize(Map<String, List<String>> raw) {
        if (raw == null || raw.isEmpty()) {
            throw new IllegalStateException("Service patterns file is empty");
        }

        Map<String, List<String>> result = new LinkedHashMap<>();
        for (Map.Entry<String, List<String>> entry : raw.entrySet()) {
            String type = normalizeType(entry.getKey());
            if (type == null) {
                continue;
            }

            LinkedHashSet<String> unique = new LinkedHashSet<>();
            if (entry.getValue() != null) {
                for (String value : entry.getValue()) {
                    String phrase = normalizePhrase(value);
                    if (phrase != null) {
                        unique.add(phrase);
                    }
                }
            }
            if (!unique.isEmpty()) {
                result.put(type, List.copyOf(unique));
            }
        }

        if (result.isEmpty()) {
            throw new IllegalStateException("Service patterns file does not contain valid entries");
        }
        return result;
    }

    private List<ServicePattern> flatten(Map<String, List<String>> source) {
        List<ServicePattern> result = new ArrayList<>();
        for (Map.Entry<String, List<String>> entry : source.entrySet()) {
            for (String phrase : entry.getValue()) {
                result.add(new ServicePattern(entry.getKey(), phrase));
            }
        }
        return result;
    }

    private String normalizeType(String value) {
        if (value == null || value.isBlank()) {
            return null;
        }
        return value.trim().toLowerCase(Locale.ROOT);
    }

    private String normalizePhrase(String value) {
        if (value == null || value.isBlank()) {
            return null;
        }
        String normalized = value
                .replace('\u00A0', ' ')
                .replace('\u2007', ' ')
                .replace('\u202F', ' ')
                .replaceAll("\\s+", " ")
                .trim()
                .toLowerCase(Locale.ROOT);
        return normalized.isBlank() ? null : normalized;
    }
}
