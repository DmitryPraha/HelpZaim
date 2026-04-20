package com.helpzaim.refund.contractanalysis.service.impl;

import com.helpzaim.refund.common.enums.CompanyType;
import com.helpzaim.refund.common.util.DomainNormalizer;
import com.helpzaim.refund.contractanalysis.model.structured.CompanyData;
import com.helpzaim.refund.contractanalysis.service.CompanyResolver;
import com.helpzaim.refund.persistence.entity.CompanyEntity;
import com.helpzaim.refund.persistence.entity.MfoCompanyEntity;
import com.helpzaim.refund.persistence.repository.CompanyRepository;
import com.helpzaim.refund.persistence.repository.MfoCompanyRepository;
import org.springframework.stereotype.Service;

import java.util.List;
import java.util.Locale;
import java.util.Optional;

@Service
public class CompanyResolverImpl implements CompanyResolver {

    private final CompanyRepository companyRepository;
    private final MfoCompanyRepository mfoCompanyRepository;

    public CompanyResolverImpl(
            CompanyRepository companyRepository,
            MfoCompanyRepository mfoCompanyRepository
    ) {
        this.companyRepository = companyRepository;
        this.mfoCompanyRepository = mfoCompanyRepository;
    }

    @Override
    public Optional<CompanyData> resolveByDomain(String domain) {
        String normalizedDomain = DomainNormalizer.normalize(domain);
        if (normalizedDomain == null) {
            return Optional.empty();
        }

        return mfoCompanyRepository.findFirstByCompanyDomainIgnoreCaseOrderByUpdatedAtDesc(normalizedDomain)
                .map(this::toDataFromMfo);
    }

    @Override
    public Optional<CompanyData> resolveByInn(String inn) {
        if (inn == null || inn.isBlank()) {
            return Optional.empty();
        }

        Optional<CompanyData> base = companyRepository.findFirstByInn(inn).map(this::toData);
        if (base.isPresent()) {
            return base;
        }
        return mfoCompanyRepository.findFirstByInn(inn).map(this::toDataFromMfo);
    }

    @Override
    public Optional<CompanyData> resolveByName(String name, CompanyType preferredType) {
        if (name == null || name.isBlank()) {
            return Optional.empty();
        }

        String normalized = normalizeName(name);
        if (normalized.isBlank()) {
            return Optional.empty();
        }

        List<CompanyEntity> candidates = preferredType == null
                ? companyRepository.findTop10ByNormalizedNameContainingOrderByUpdatedAtDesc(normalized)
                : companyRepository.findTop10ByTypeAndNormalizedNameContainingOrderByUpdatedAtDesc(preferredType, normalized);

        Optional<CompanyData> fromBase = candidates.stream()
                .sorted((a, b) -> Integer.compare(score(b.getNormalizedName(), normalized), score(a.getNormalizedName(), normalized)))
                .findFirst()
                .map(this::toData);
        if (fromBase.isPresent()) {
            return fromBase;
        }

        if (preferredType != null && preferredType != CompanyType.MFO) {
            return Optional.empty();
        }

        return mfoCompanyRepository.findTop10ByNormalizedNameContainingOrderByUpdatedAtDesc(normalized).stream()
                .sorted((a, b) -> Integer.compare(score(b.getNormalizedName(), normalized), score(a.getNormalizedName(), normalized)))
                .findFirst()
                .map(this::toDataFromMfo);
    }

    @Override
    public CompanyData fallback(String name, String inn, CompanyType type) {
        return new CompanyData(name, inn, null, null, type);
    }

    private CompanyData toData(CompanyEntity entity) {
        return new CompanyData(
                entity.getName(),
                entity.getInn(),
                entity.getAddress(),
                null,
                entity.getType()
        );
    }

    private CompanyData toDataFromMfo(MfoCompanyEntity entity) {
        String name = entity.getCompanyName() == null || entity.getCompanyName().isBlank()
                ? entity.getCompanyDomain()
                : entity.getCompanyName();
        return new CompanyData(
                name,
                entity.getInn(),
                null,
                entity.getCompanyDomain(),
                CompanyType.MFO
        );
    }

    private String normalizeName(String value) {
        return value.toLowerCase(Locale.ROOT)
                .replace('«', ' ')
                .replace('»', ' ')
                .replace('"', ' ')
                .replaceAll("[^\\p{L}\\d\\s]+", " ")
                .replaceAll("\\s+", " ")
                .trim();
    }

    private int score(String candidate, String requested) {
        if (candidate == null) {
            return 0;
        }
        if (candidate.equals(requested)) {
            return 100;
        }
        if (candidate.contains(requested) || requested.contains(candidate)) {
            return 80;
        }
        return longestCommonPrefix(candidate, requested);
    }

    private int longestCommonPrefix(String left, String right) {
        int max = Math.min(left.length(), right.length());
        int count = 0;
        for (int i = 0; i < max; i++) {
            if (left.charAt(i) != right.charAt(i)) {
                break;
            }
            count++;
        }
        return count;
    }
}
