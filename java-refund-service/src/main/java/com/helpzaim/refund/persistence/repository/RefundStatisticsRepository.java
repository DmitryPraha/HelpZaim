package com.helpzaim.refund.persistence.repository;

import com.helpzaim.refund.persistence.entity.RefundStatisticsEntity;
import org.springframework.data.jpa.repository.JpaRepository;

import java.util.Optional;

public interface RefundStatisticsRepository extends JpaRepository<RefundStatisticsEntity, Long> {
    Optional<RefundStatisticsEntity> findByCompanyDomain(String companyDomain);
}
