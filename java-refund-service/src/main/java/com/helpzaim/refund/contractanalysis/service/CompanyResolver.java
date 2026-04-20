package com.helpzaim.refund.contractanalysis.service;

import com.helpzaim.refund.common.enums.CompanyType;
import com.helpzaim.refund.contractanalysis.model.structured.CompanyData;

import java.util.Optional;

public interface CompanyResolver {
    Optional<CompanyData> resolveByDomain(String domain);

    Optional<CompanyData> resolveByInn(String inn);

    Optional<CompanyData> resolveByName(String name, CompanyType preferredType);

    default Optional<CompanyData> resolve(String domain, String name, String inn, CompanyType preferredType) {
        if (domain != null && !domain.isBlank()) {
            Optional<CompanyData> byDomain = resolveByDomain(domain);
            if (byDomain.isPresent()) {
                return byDomain;
            }
        }
        if (inn != null && !inn.isBlank()) {
            Optional<CompanyData> byInn = resolveByInn(inn);
            if (byInn.isPresent()) {
                return byInn;
            }
        }
        if (name != null && !name.isBlank()) {
            return resolveByName(name, preferredType);
        }
        return Optional.empty();
    }

    CompanyData fallback(String name, String inn, CompanyType type);
}
