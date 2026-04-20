package com.helpzaim.refund.persistence.repository;

import com.helpzaim.refund.persistence.entity.CaseAnalysisEntity;
import com.helpzaim.refund.persistence.entity.CaseEntity;
import org.springframework.data.jpa.repository.JpaRepository;

import java.util.Optional;

public interface CaseAnalysisRepository extends JpaRepository<CaseAnalysisEntity, Long> {
    Optional<CaseAnalysisEntity> findByCaseEntity(CaseEntity caseEntity);
}
