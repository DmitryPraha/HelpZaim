package com.helpzaim.refund.knowledge.service;

import com.helpzaim.refund.persistence.entity.RefundStatisticsEntity;

import java.math.BigDecimal;
import java.util.Collection;
import java.util.List;
import java.util.Optional;

public interface RefundStatisticsService {
    Optional<RefundStatisticsEntity> findByDomain(String domain);

    List<String> inferTypicalServices(String domain, BigDecimal loanAmount, BigDecimal insuranceAmount);

    int rebuildForDomains(Collection<String> domains);
}
