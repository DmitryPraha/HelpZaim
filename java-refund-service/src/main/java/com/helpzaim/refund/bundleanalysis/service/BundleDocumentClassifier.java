package com.helpzaim.refund.bundleanalysis.service;

import com.helpzaim.refund.bundleanalysis.model.BundleDocumentType;
import com.helpzaim.refund.contractanalysis.model.ContractDocumentType;
import com.helpzaim.refund.contractanalysis.model.DocumentTypeClassificationResult;
import com.helpzaim.refund.contractanalysis.service.DocumentTypeClassifier;
import org.springframework.stereotype.Service;

import java.math.BigDecimal;
import java.util.Locale;

@Service
public class BundleDocumentClassifier {

    private final DocumentTypeClassifier documentTypeClassifier;

    public BundleDocumentClassifier(DocumentTypeClassifier documentTypeClassifier) {
        this.documentTypeClassifier = documentTypeClassifier;
    }

    public ClassifiedBundleDocument classify(String originalName, String roleKey, String text) {
        String haystack = ((originalName == null ? "" : originalName) + " " + (roleKey == null ? "" : roleKey) + " " + (text == null ? "" : text))
                .toLowerCase(Locale.ROOT);

        BundleDocumentType heuristicType = classifyByHeuristics(haystack);
        if (heuristicType != BundleDocumentType.UNKNOWN) {
            return new ClassifiedBundleDocument(heuristicType, BigDecimal.valueOf(0.82d));
        }

        DocumentTypeClassificationResult result = documentTypeClassifier.classify(text == null ? "" : text);
        return new ClassifiedBundleDocument(map(result.documentType()), result.confidence());
    }

    private BundleDocumentType classifyByHeuristics(String haystack) {
        boolean mortgageSignals = haystack.contains("ипотек")
                || haystack.contains("закладн")
                || haystack.contains("предмет ипотеки")
                || haystack.contains("залог недвиж");
        boolean creditContractSignals = haystack.contains("договор кредита")
                || haystack.contains("договор потребительского кредита")
                || haystack.contains("потребительского кредита")
                || haystack.contains("кредитный лимит")
                || haystack.contains("лимит кредитования")
                || haystack.contains("кредитная карта");
        boolean loanContractSignals = haystack.contains("договор займа")
                || haystack.contains("индивидуальные условия")
                || haystack.contains("договор кредита")
                || haystack.contains("договор потребительского кредита")
                || haystack.contains("договор потребительского займа")
                || haystack.contains("заемщик")
                || haystack.contains("кредитор");

        if (haystack.contains("заявление о предоставлении дополнительных услуг")
                || haystack.contains("add_services_application")
                || haystack.contains("additional_service")
                || haystack.contains("заявление на подключение услуг")
                || haystack.contains("подключение платных услуг")) {
            return BundleDocumentType.ADDITIONAL_SERVICES_STATEMENT;
        }
        if (haystack.contains("заявление на оказание дистанционных информационных услуг медицинского характера")
                || haystack.contains("заявление на оказание медицинских услуг")
                || ((haystack.contains("телемедицина")
                || haystack.contains("онлайн-доктор")
                || haystack.contains("электронный доктор"))
                && (haystack.contains("заявление") || haystack.contains("оферта") || haystack.contains("application")))) {
            return BundleDocumentType.MEDICAL_SERVICE_APPLICATION;
        }
        if (haystack.contains("заявление на получение консультационно-юридических услуг")
                || (haystack.contains("консультационно-юридических услуг")
                && (haystack.contains("заявление") || haystack.contains("оферта") || haystack.contains("application")))
                || (haystack.contains("еюс") && haystack.contains("заявление"))
                || (haystack.contains("amulex") && haystack.contains("заявление"))) {
            return BundleDocumentType.LEGAL_SERVICE_APPLICATION;
        }
        if (haystack.contains("ключевой информационный документ")
                || haystack.contains("кид")
                || haystack.contains("insurance_kid")) {
            return BundleDocumentType.INSURANCE_KID;
        }
        if (haystack.contains("заявление о включении в договор страхования")
                || haystack.contains("заявление на страхование")
                || haystack.contains("добровольное оформление дополнительной услуги")
                || haystack.contains("insurance_application")) {
            return BundleDocumentType.INSURANCE_APPLICATION;
        }
        if (haystack.contains("страховой полис")
                || haystack.contains("договор страхования")
                || haystack.contains("кид")
                || haystack.contains("ключевой информационный документ")
                || haystack.contains("страховщик")) {
            return BundleDocumentType.INSURANCE_POLICY;
        }
        if (haystack.contains("претенз")
                || haystack.contains("заявление на возврат")
                || haystack.contains("на возврат денежных средств")) {
            return BundleDocumentType.CLAIM;
        }
        if (loanContractSignals) {
            return BundleDocumentType.LOAN_CONTRACT;
        }
        if (haystack.contains("заявление об отказе")
                || haystack.contains("отказ от услуги")
                || haystack.contains("отказ от дополнительных услуг")
                || haystack.contains("расторжени")
                || haystack.contains("расторжен")
                || haystack.contains("rejection")) {
            return BundleDocumentType.REJECTION_FORM;
        }
        if (haystack.contains("лиценз")
                || haystack.contains("лицензионный ключ")
                || haystack.contains("cashmed")
                || haystack.contains("velstar")
                || haystack.contains("клик it")
                || haystack.contains("clickservice")
                || haystack.contains("витамед")
                || haystack.contains("unisafe")
                || haystack.contains("eqscoreplus")) {
            return BundleDocumentType.SOFTWARE_LICENSE;
        }
        if (haystack.contains("сертификат")
                || haystack.contains("service certificate")) {
            return BundleDocumentType.SERVICE_CERTIFICATE;
        }
        if (haystack.contains("payment_receipt")
                || haystack.contains("payment_proof")
                || haystack.contains("подтверждение платежа")) {
            return BundleDocumentType.PAYMENT_RECEIPT;
        }
        if (haystack.contains("квитанц")
                || haystack.contains("чек")
                || haystack.contains("receipt")) {
            return BundleDocumentType.RECEIPT;
        }
        if (haystack.contains("история")
                || haystack.contains("пополнение")
                || haystack.contains("выплата по претензии")
                || haystack.contains("screen")
                || haystack.contains("личного кабинета")) {
            return BundleDocumentType.SCREEN_OR_ACCOUNT_SUMMARY;
        }
        if (haystack.contains("паспорт")
                || haystack.contains("согласие на обработку персональных данных")) {
            return BundleDocumentType.PERSONAL_DATA_DOC;
        }
        if (mortgageSignals) {
            return BundleDocumentType.MORTGAGE_CONTRACT;
        }
        if (creditContractSignals) {
            return BundleDocumentType.CREDIT_CONTRACT;
        }
        if (loanContractSignals) {
            return BundleDocumentType.LOAN_CONTRACT;
        }

        return BundleDocumentType.UNKNOWN;
    }

    private BundleDocumentType map(ContractDocumentType type) {
        return switch (type) {
            case MFO_LOAN -> BundleDocumentType.LOAN_CONTRACT;
            case MORTGAGE -> BundleDocumentType.MORTGAGE_CONTRACT;
            case BANK_CONSUMER_LOAN, AUTO_LOAN, CREDIT_CARD -> BundleDocumentType.CREDIT_CONTRACT;
            case INSURANCE_POLICY -> BundleDocumentType.INSURANCE_POLICY;
            case UNKNOWN -> BundleDocumentType.UNKNOWN;
        };
    }

    public record ClassifiedBundleDocument(BundleDocumentType type, BigDecimal confidence) {
    }
}
