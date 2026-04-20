package com.helpzaim.refund.persistence.repository;

import com.helpzaim.refund.persistence.entity.MfoCompanyEntity;
import org.springframework.data.jpa.repository.JpaRepository;

import java.util.List;
import java.util.Optional;

public interface MfoCompanyRepository extends JpaRepository<MfoCompanyEntity, Long> {
    Optional<MfoCompanyEntity> findFirstByCompanyDomainIgnoreCaseOrderByUpdatedAtDesc(String companyDomain);

    Optional<MfoCompanyEntity> findFirstByInn(String inn);

    List<MfoCompanyEntity> findTop10ByNormalizedNameContainingOrderByUpdatedAtDesc(String normalizedName);

    List<MfoCompanyEntity> findAllByCompanyDomain(String companyDomain);

    void deleteAllBySourceFile(String sourceFile);
}
