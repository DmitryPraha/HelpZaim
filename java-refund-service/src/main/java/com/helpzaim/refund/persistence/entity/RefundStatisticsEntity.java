package com.helpzaim.refund.persistence.entity;

import jakarta.persistence.Column;
import jakarta.persistence.Entity;
import jakarta.persistence.GeneratedValue;
import jakarta.persistence.GenerationType;
import jakarta.persistence.Id;
import jakarta.persistence.Table;

import java.math.BigDecimal;

@Entity
@Table(name = "refund_statistics")
public class RefundStatisticsEntity extends BaseAuditableEntity {

    @Id
    @GeneratedValue(strategy = GenerationType.IDENTITY)
    private Long id;

    @Column(name = "company_domain", nullable = false, unique = true, length = 255)
    private String companyDomain;

    @Column(name = "avg_loan", nullable = false, precision = 18, scale = 2)
    private BigDecimal avgLoan = BigDecimal.ZERO;

    @Column(name = "avg_insurance", nullable = false, precision = 18, scale = 2)
    private BigDecimal avgInsurance = BigDecimal.ZERO;

    @Column(name = "success_rate", nullable = false, precision = 5, scale = 4)
    private BigDecimal successRate = BigDecimal.ZERO;

    public Long getId() {
        return id;
    }

    public void setId(Long id) {
        this.id = id;
    }

    public String getCompanyDomain() {
        return companyDomain;
    }

    public void setCompanyDomain(String companyDomain) {
        this.companyDomain = companyDomain;
    }

    public BigDecimal getAvgLoan() {
        return avgLoan;
    }

    public void setAvgLoan(BigDecimal avgLoan) {
        this.avgLoan = avgLoan;
    }

    public BigDecimal getAvgInsurance() {
        return avgInsurance;
    }

    public void setAvgInsurance(BigDecimal avgInsurance) {
        this.avgInsurance = avgInsurance;
    }

    public BigDecimal getSuccessRate() {
        return successRate;
    }

    public void setSuccessRate(BigDecimal successRate) {
        this.successRate = successRate;
    }
}
