package com.helpzaim.refund.insurance.service.impl;

import com.helpzaim.refund.contractanalysis.model.ContractAnalysisResult;
import com.helpzaim.refund.insurance.model.InsuranceDetectionResult;
import com.helpzaim.refund.insurance.service.InsuranceDetectionService;
import org.slf4j.Logger;
import org.slf4j.LoggerFactory;
import org.springframework.stereotype.Service;

import java.math.BigDecimal;
import java.math.RoundingMode;
import java.util.ArrayList;
import java.util.List;
import java.util.Locale;

@Service
public class InsuranceDetectionServiceImpl implements InsuranceDetectionService {

    private static final Logger log = LoggerFactory.getLogger(InsuranceDetectionServiceImpl.class);

    private static final List<String> INSURANCE_KEYWORDS = List.of(
            "страхование",
            "страховая премия",
            "страховой продукт",
            "страховщик"
    );

    @Override
    public InsuranceDetectionResult detect(String text, ContractAnalysisResult analysisResult) {
        String normalized = text == null ? "" : text.toLowerCase(Locale.ROOT);
        List<String> detectedKeywords = new ArrayList<>();
        for (String keyword : INSURANCE_KEYWORDS) {
            if (normalized.contains(keyword)) {
                detectedKeywords.add(keyword);
            }
        }

        BigDecimal insuranceAmount = analysisResult.insuranceAmount();
        boolean amountPositive = insuranceAmount != null && insuranceAmount.compareTo(BigDecimal.ZERO) > 0;
        boolean hasInsurance = amountPositive || !detectedKeywords.isEmpty();

        BigDecimal confidence = calculateConfidence(detectedKeywords.size(), amountPositive, hasInsurance);
        log.info("Insurance detection completed: hasInsurance={}, insuranceAmount={}, keywords={}, confidence={}",
                hasInsurance, insuranceAmount, detectedKeywords, confidence);

        return new InsuranceDetectionResult(
                hasInsurance,
                insuranceAmount,
                confidence,
                detectedKeywords
        );
    }

    private BigDecimal calculateConfidence(int keywordMatches, boolean amountPositive, boolean hasInsurance) {
        if (!hasInsurance) {
            return BigDecimal.valueOf(0.10).setScale(4, RoundingMode.HALF_UP);
        }

        double score = 0.45d;
        score += Math.min(0.35d, keywordMatches * 0.12d);
        if (amountPositive) {
            score += 0.20d;
        }

        score = Math.max(0.0d, Math.min(0.99d, score));
        return BigDecimal.valueOf(score).setScale(4, RoundingMode.HALF_UP);
    }
}
