package com.helpzaim.refund.persistence.repository;

import com.helpzaim.refund.persistence.entity.CaseEntity;
import com.helpzaim.refund.persistence.entity.CaseEventEntity;
import org.springframework.data.jpa.repository.JpaRepository;

import java.util.List;

public interface CaseEventRepository extends JpaRepository<CaseEventEntity, Long> {
    List<CaseEventEntity> findAllByCaseEntityOrderByCreatedAtAsc(CaseEntity caseEntity);
}
