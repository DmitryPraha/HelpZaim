package com.helpzaim.refund.persistence.repository;

import com.helpzaim.refund.persistence.entity.UploadedFileEntity;
import org.springframework.data.jpa.repository.JpaRepository;

public interface UploadedFileRepository extends JpaRepository<UploadedFileEntity, Long> {
}
