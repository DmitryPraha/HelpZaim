package com.helpzaim.refund.contractanalysis.service.impl;

import com.helpzaim.refund.contractanalysis.model.CoolingPeriodResult;
import com.helpzaim.refund.contractanalysis.service.CoolingPeriodCalculator;
import org.springframework.stereotype.Service;

import java.time.LocalDate;
import java.time.temporal.ChronoUnit;

@Service
public class CoolingPeriodCalculatorImpl implements CoolingPeriodCalculator {

    private static final int COOLING_PERIOD_DAYS = 30;

    @Override
    public CoolingPeriodResult calculate(LocalDate contractDate) {
        if (contractDate == null) {
            return new CoolingPeriodResult(null, false);
        }

        LocalDate today = LocalDate.now();
        long elapsedDays = ChronoUnit.DAYS.between(contractDate, today);
        int daysLeft = (int) (COOLING_PERIOD_DAYS - elapsedDays);
        boolean valid = elapsedDays >= 0 && daysLeft >= 0;

        return new CoolingPeriodResult(daysLeft, valid);
    }
}
