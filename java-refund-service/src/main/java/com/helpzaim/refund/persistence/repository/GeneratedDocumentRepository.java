package com.helpzaim.refund.persistence.repository;

import com.helpzaim.refund.persistence.entity.CaseEntity;
import com.helpzaim.refund.persistence.entity.GeneratedDocumentEntity;
import org.springframework.data.jpa.repository.JpaRepository;

import java.util.List;
import java.util.Optional;

public interface GeneratedDocumentRepository extends JpaRepository<GeneratedDocumentEntity, Long> {
    List<GeneratedDocumentEntity> findAllByCaseEntity(CaseEntity caseEntity);

    Optional<GeneratedDocumentEntity> findByIdAndCaseEntity(Long id, CaseEntity caseEntity);

    void deleteAllByCaseEntity(CaseEntity caseEntity);
}
