package com.helpzaim.refund.persistence.repository;

import com.helpzaim.refund.persistence.entity.CaseEntity;
import org.springframework.data.jpa.repository.JpaRepository;

import java.util.Optional;
import java.util.UUID;

public interface CaseRepository extends JpaRepository<CaseEntity, Long> {
    Optional<CaseEntity> findByUuid(UUID uuid);
}
