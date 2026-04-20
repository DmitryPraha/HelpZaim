package com.helpzaim.refund.contractanalysis.service.impl;

import com.helpzaim.refund.common.enums.CompanyType;
import com.helpzaim.refund.contractanalysis.model.structured.BorrowerData;
import com.helpzaim.refund.contractanalysis.model.structured.ClaimDocument;
import com.helpzaim.refund.contractanalysis.model.structured.CompanyData;
import com.helpzaim.refund.contractanalysis.model.structured.ContractData;
import com.helpzaim.refund.contractanalysis.model.structured.ServiceItem;
import com.helpzaim.refund.contractanalysis.rules.ContractRuleEngine;
import com.helpzaim.refund.contractanalysis.service.CoolingPeriodCalculator;
import com.helpzaim.refund.contractanalysis.service.CompanyResolver;
import com.helpzaim.refund.contractanalysis.service.UniversalContractExtractor;
import org.springframework.stereotype.Service;

import java.util.List;

@Service
public class UniversalContractExtractorImpl implements UniversalContractExtractor {

    private static final List<String> DEFAULT_LEGAL_BASIS = List.of(
            "п. 2.5 ст. 7 Федерального закона №353-ФЗ «О потребительском кредите (займе)»",
            "ст. 16 Закона РФ «О защите прав потребителей»",
            "ст. 32 Закона РФ «О защите прав потребителей»"
    );

    private static final List<String> DEFAULT_ATTACHMENTS = List.of(
            "Копия паспорта",
            "Копия договора займа",
            "Копии документов об оплате дополнительных услуг"
    );

    private final ContractRuleEngine ruleEngine;
    private final CompanyResolver companyResolver;
    private final CoolingPeriodCalculator coolingPeriodCalculator;

    public UniversalContractExtractorImpl(
            ContractRuleEngine ruleEngine,
            CompanyResolver companyResolver,
            CoolingPeriodCalculator coolingPeriodCalculator
    ) {
        this.ruleEngine = ruleEngine;
        this.companyResolver = companyResolver;
        this.coolingPeriodCalculator = coolingPeriodCalculator;
    }

    @Override
    public ClaimDocument extractClaimDocument(String rawText) {
        ContractRuleEngine.RuleEngineResult extracted = ruleEngine.extract(rawText);

        CompanyData lender = resolveCompany(
                extracted.lenderName(),
                extracted.lenderInn(),
                CompanyType.MFO
        );

        CompanyData insurer = extracted.bestInsurerName()
                .map(name -> resolveCompany(name, null, CompanyType.INSURER))
                .orElse(null);

        CompanyData agent = extracted.bestAgentName()
                .map(name -> resolveCompany(name, null, CompanyType.AGENT))
                .orElse(null);

        BorrowerData borrower = extracted.borrowerData();
        List<ServiceItem> services = extracted.services();

        ContractData contractData = new ContractData(
                extracted.contractNumber(),
                extracted.contractDate(),
                lender,
                insurer,
                agent,
                services,
                extracted.totalChargedAmount()
        );

        CompanyData recipient = insurer != null ? insurer : (agent != null ? agent : lender);
        String claimText = buildClaimText(recipient, contractData);
        var coolingPeriod = coolingPeriodCalculator.calculate(extracted.contractDate());

        return new ClaimDocument(
                recipient,
                borrower,
                contractData,
                DEFAULT_LEGAL_BASIS,
                claimText,
                DEFAULT_ATTACHMENTS,
                coolingPeriod.daysLeft(),
                coolingPeriod.valid()
        );
    }

    private CompanyData resolveCompany(String name, String inn, CompanyType type) {
        if (inn != null && !inn.isBlank()) {
            return companyResolver.resolveByInn(inn).orElseGet(() -> companyResolver.fallback(name, inn, type));
        }
        if (name != null && !name.isBlank()) {
            return companyResolver.resolveByName(name, type).orElseGet(() -> companyResolver.fallback(name, null, type));
        }
        return companyResolver.fallback(null, null, type);
    }

    private String buildClaimText(CompanyData recipient, ContractData contractData) {
        String recipientName = recipient == null || recipient.name() == null
                ? "адресата по договору"
                : recipient.name();
        String contractNumber = contractData.contractNumber() == null ? "не указан" : contractData.contractNumber();
        String contractDate = contractData.contractDate() == null ? "не указана" : contractData.contractDate().toString();
        String amount = contractData.totalChargedAmount() == null
                ? "сумма будет уточнена"
                : contractData.totalChargedAmount().toPlainString() + " RUB";

        return "Прошу прекратить оказание дополнительных услуг и вернуть денежные средства по договору № "
                + contractNumber
                + " от " + contractDate
                + ". Адресат требования: " + recipientName
                + ". Сумма к возврату: " + amount + ".";
    }
}
