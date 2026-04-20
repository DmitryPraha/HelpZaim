package com.helpzaim.refund.knowledge.service.impl;

import com.helpzaim.refund.common.util.DomainNormalizer;
import com.helpzaim.refund.knowledge.service.RefundStatisticsService;
import com.helpzaim.refund.persistence.entity.MfoCompanyEntity;
import com.helpzaim.refund.persistence.entity.RefundStatisticsEntity;
import com.helpzaim.refund.persistence.repository.MfoCompanyRepository;
import com.helpzaim.refund.persistence.repository.RefundStatisticsRepository;
import org.springframework.stereotype.Service;
import org.springframework.transaction.annotation.Transactional;

import java.math.BigDecimal;
import java.math.RoundingMode;
import java.util.ArrayList;
import java.util.Collection;
import java.util.LinkedHashSet;
import java.util.List;
import java.util.Locale;
import java.util.Optional;
import java.util.Set;

@Service
public class RefundStatisticsServiceImpl implements RefundStatisticsService {

    private final RefundStatisticsRepository refundStatisticsRepository;
    private final MfoCompanyRepository mfoCompanyRepository;

    public RefundStatisticsServiceImpl(
            RefundStatisticsRepository refundStatisticsRepository,
            MfoCompanyRepository mfoCompanyRepository
    ) {
        this.refundStatisticsRepository = refundStatisticsRepository;
        this.mfoCompanyRepository = mfoCompanyRepository;
    }

    @Override
    @Transactional(readOnly = true)
    public Optional<RefundStatisticsEntity> findByDomain(String domain) {
        String normalized = DomainNormalizer.normalize(domain);
        if (normalized == null) {
            return Optional.empty();
        }
        return refundStatisticsRepository.findByCompanyDomain(normalized);
    }

    @Override
    @Transactional(readOnly = true)
    public List<String> inferTypicalServices(String domain, BigDecimal loanAmount, BigDecimal insuranceAmount) {
        BigDecimal ratio = insuranceRatio(domain, loanAmount, insuranceAmount);
        Set<String> services = new LinkedHashSet<>();

        services.add("страхование");
        if (ratio.compareTo(BigDecimal.valueOf(0.12)) >= 0) {
            services.add("дополнительные платные услуги");
        }
        if (ratio.compareTo(BigDecimal.valueOf(0.22)) >= 0) {
            services.add("телемедицина");
        }
        if (ratio.compareTo(BigDecimal.valueOf(0.30)) >= 0) {
            services.add("юридические консультации");
        }
        if (ratio.compareTo(BigDecimal.valueOf(0.38)) >= 0) {
            services.add("рекуррентные платежи");
        }
        return new ArrayList<>(services);
    }

    @Override
    @Transactional
    public int rebuildForDomains(Collection<String> domains) {
        if (domains == null || domains.isEmpty()) {
            return 0;
        }

        int updated = 0;
        for (String raw : domains) {
            String domain = DomainNormalizer.normalize(raw);
            if (domain == null) {
                continue;
            }

            List<MfoCompanyEntity> entries = mfoCompanyRepository.findAllByCompanyDomain(domain);
            if (entries.isEmpty()) {
                continue;
            }

            BigDecimal avgLoan = average(entries.stream()
                    .map(MfoCompanyEntity::getLoanAmount)
                    .toList());
            BigDecimal avgInsurance = average(entries.stream()
                    .map(MfoCompanyEntity::getInsuranceAmount)
                    .toList());

            long successCount = entries.stream()
                    .filter(item -> Boolean.TRUE.equals(item.getRefundSuccess()))
                    .count();
            long outcomes = entries.stream()
                    .filter(item -> item.getRefundSuccess() != null)
                    .count();

            BigDecimal successRate;
            if (outcomes > 0) {
                successRate = BigDecimal.valueOf(successCount)
                        .divide(BigDecimal.valueOf(outcomes), 4, RoundingMode.HALF_UP);
            } else {
                successRate = heuristicSuccessRate(avgLoan, avgInsurance);
            }

            RefundStatisticsEntity stats = refundStatisticsRepository.findByCompanyDomain(domain)
                    .orElseGet(RefundStatisticsEntity::new);
            stats.setCompanyDomain(domain);
            stats.setAvgLoan(avgLoan);
            stats.setAvgInsurance(avgInsurance);
            stats.setSuccessRate(successRate);
            refundStatisticsRepository.save(stats);
            updated++;
        }
        return updated;
    }

    private BigDecimal insuranceRatio(String domain, BigDecimal loanAmount, BigDecimal insuranceAmount) {
        Optional<RefundStatisticsEntity> stats = findByDomain(domain);
        BigDecimal loan = loanAmount != null
                ? loanAmount
                : stats.map(RefundStatisticsEntity::getAvgLoan).orElse(BigDecimal.ZERO);
        BigDecimal insurance = insuranceAmount != null
                ? insuranceAmount
                : stats.map(RefundStatisticsEntity::getAvgInsurance).orElse(BigDecimal.ZERO);
        return ratio(loan, insurance);
    }

    private BigDecimal ratio(BigDecimal loanAmount, BigDecimal insuranceAmount) {
        if (loanAmount == null || insuranceAmount == null || loanAmount.compareTo(BigDecimal.ZERO) <= 0) {
            return BigDecimal.ZERO;
        }
        return insuranceAmount.divide(loanAmount, 4, RoundingMode.HALF_UP);
    }

    private BigDecimal average(List<BigDecimal> values) {
        BigDecimal sum = BigDecimal.ZERO;
        int count = 0;
        for (BigDecimal value : values) {
            if (value == null || value.compareTo(BigDecimal.ZERO) <= 0) {
                continue;
            }
            sum = sum.add(value);
            count++;
        }
        if (count == 0) {
            return BigDecimal.ZERO.setScale(2, RoundingMode.HALF_UP);
        }
        return sum.divide(BigDecimal.valueOf(count), 2, RoundingMode.HALF_UP);
    }

    private BigDecimal heuristicSuccessRate(BigDecimal avgLoan, BigDecimal avgInsurance) {
        BigDecimal ratio = ratio(avgLoan, avgInsurance);
        BigDecimal base = BigDecimal.valueOf(0.52);
        if (ratio.compareTo(BigDecimal.valueOf(0.15)) >= 0) {
            base = base.add(BigDecimal.valueOf(0.08));
        }
        if (ratio.compareTo(BigDecimal.valueOf(0.30)) >= 0) {
            base = base.add(BigDecimal.valueOf(0.06));
        }
        if (avgInsurance.compareTo(BigDecimal.valueOf(3000)) >= 0) {
            base = base.add(BigDecimal.valueOf(0.04));
        }
        return clamp(base, BigDecimal.valueOf(0.30), BigDecimal.valueOf(0.90))
                .setScale(4, RoundingMode.HALF_UP);
    }

    private BigDecimal clamp(BigDecimal value, BigDecimal min, BigDecimal max) {
        BigDecimal bounded = value;
        if (bounded.compareTo(min) < 0) {
            bounded = min;
        }
        if (bounded.compareTo(max) > 0) {
            bounded = max;
        }
        return bounded;
    }
}
