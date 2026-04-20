package com.helpzaim.refund.persistence.repository;

import com.helpzaim.refund.common.enums.CompanyType;
import com.helpzaim.refund.persistence.entity.CompanyEntity;
import org.springframework.data.jpa.repository.JpaRepository;

import java.util.List;
import java.util.Optional;

public interface CompanyRepository extends JpaRepository<CompanyEntity, Long> {
    Optional<CompanyEntity> findFirstByInn(String inn);

    List<CompanyEntity> findTop10ByNormalizedNameContainingOrderByUpdatedAtDesc(String normalizedName);

    List<CompanyEntity> findTop10ByTypeAndNormalizedNameContainingOrderByUpdatedAtDesc(
            CompanyType type,
            String normalizedName
    );
}
