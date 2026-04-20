package com.helpzaim.refund.contractanalysis.service;

import com.helpzaim.refund.contractanalysis.model.CoolingPeriodResult;

import java.time.LocalDate;

public interface CoolingPeriodCalculator {
    CoolingPeriodResult calculate(LocalDate contractDate);
}
