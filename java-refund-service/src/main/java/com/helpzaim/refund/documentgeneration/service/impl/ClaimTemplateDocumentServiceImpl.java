package com.helpzaim.refund.documentgeneration.service.impl;

import com.helpzaim.refund.contractanalysis.model.structured.ClaimDocument;
import com.helpzaim.refund.contractanalysis.model.structured.CompanyData;
import com.helpzaim.refund.contractanalysis.model.structured.ContractData;
import com.helpzaim.refund.contractanalysis.model.structured.ServiceItem;
import com.helpzaim.refund.documentgeneration.model.GeneratedClaimArtifact;
import com.helpzaim.refund.documentgeneration.service.ClaimTemplateDocumentService;
import org.docx4j.Docx4J;
import org.docx4j.model.datastorage.migration.VariablePrepare;
import org.docx4j.openpackaging.exceptions.Docx4JException;
import org.docx4j.openpackaging.packages.WordprocessingMLPackage;
import org.docx4j.openpackaging.parts.WordprocessingML.MainDocumentPart;
import org.springframework.stereotype.Service;

import java.io.IOException;
import java.io.InputStream;
import java.io.OutputStream;
import java.math.BigDecimal;
import java.math.RoundingMode;
import java.nio.file.Files;
import java.nio.file.Path;
import java.time.LocalDate;
import java.time.format.DateTimeFormatter;
import java.util.HashMap;
import java.util.List;
import java.util.Map;
import java.util.stream.Collectors;

@Service
public class ClaimTemplateDocumentServiceImpl implements ClaimTemplateDocumentService {

    private static final DateTimeFormatter DATE_FORMATTER = DateTimeFormatter.ofPattern("dd.MM.yyyy");
    private static final String TEMPLATE_FILE = "universal_claim_template.docx";
    private static final String TEMPLATE_CLASSPATH = "templates/documents/" + TEMPLATE_FILE;

    @Override
    public GeneratedClaimArtifact generateClaim(ClaimDocument claimDocument, Path outputDir) {
        try {
            Files.createDirectories(outputDir);

            Path templatePath = ensureTemplate(outputDir.resolve("_templates"));
            WordprocessingMLPackage packageDoc = WordprocessingMLPackage.load(templatePath.toFile());
            VariablePrepare.prepare(packageDoc);
            packageDoc.getMainDocumentPart().variableReplace(buildVariables(claimDocument));

            Path docxPath = outputDir.resolve("generated_claim.docx");
            Path pdfPath = outputDir.resolve("generated_claim.pdf");

            Docx4J.save(packageDoc, docxPath.toFile());
            try (OutputStream outputStream = Files.newOutputStream(pdfPath)) {
                Docx4J.toPDF(packageDoc, outputStream);
            }

            return new GeneratedClaimArtifact(docxPath.toString(), pdfPath.toString());
        } catch (IOException | Docx4JException | RuntimeException e) {
            throw new IllegalStateException("Claim generation failed", e);
        } catch (Exception e) {
            throw new IllegalStateException("Claim placeholder replacement failed", e);
        }
    }

    private Path ensureTemplate(Path templateDir) throws IOException, Docx4JException {
        Files.createDirectories(templateDir);
        Path target = templateDir.resolve(TEMPLATE_FILE);
        if (Files.exists(target)) {
            try {
                WordprocessingMLPackage.load(target.toFile());
                return target;
            } catch (Exception ex) {
                Files.deleteIfExists(target);
            }
        }

        try (InputStream in = Thread.currentThread().getContextClassLoader().getResourceAsStream(TEMPLATE_CLASSPATH)) {
            if (in != null) {
                Files.copy(in, target);
                return target;
            }
        }

        createDefaultTemplate(target);
        return target;
    }

    private void createDefaultTemplate(Path path) throws Docx4JException {
        WordprocessingMLPackage pkg = WordprocessingMLPackage.createPackage();
        MainDocumentPart mdp = pkg.getMainDocumentPart();

        mdp.addStyledParagraphOfText("Heading1", "Претензия о возврате денежных средств");
        mdp.addParagraphOfText("Адресат: ${RECIPIENT_NAME}");
        mdp.addParagraphOfText("ИНН: ${RECIPIENT_INN}");
        mdp.addParagraphOfText("Адрес: ${RECIPIENT_ADDRESS}");
        mdp.addParagraphOfText("");
        mdp.addParagraphOfText("От: ${APPLICANT_NAME}");
        mdp.addParagraphOfText("Паспорт: ${APPLICANT_PASSPORT}");
        mdp.addParagraphOfText("Адрес: ${APPLICANT_ADDRESS}");
        mdp.addParagraphOfText("E-mail: ${APPLICANT_EMAIL}");
        mdp.addParagraphOfText("Телефон: ${APPLICANT_PHONE}");
        mdp.addParagraphOfText("");
        mdp.addParagraphOfText("Договор № ${CONTRACT_NUMBER} от ${CONTRACT_DATE}");
        mdp.addParagraphOfText("Кредитор: ${LENDER_NAME}");
        mdp.addParagraphOfText("Доп. услуги: ${SERVICES_BLOCK}");
        mdp.addParagraphOfText("Сумма списаний: ${TOTAL_AMOUNT}");
        mdp.addParagraphOfText("");
        mdp.addParagraphOfText("Правовое основание: ${LEGAL_BASIS_BLOCK}");
        mdp.addParagraphOfText("");
        mdp.addParagraphOfText("${CLAIM_TEXT}");
        mdp.addParagraphOfText("");
        mdp.addParagraphOfText("Приложения: ${ATTACHMENTS_BLOCK}");
        mdp.addParagraphOfText("");
        mdp.addParagraphOfText("Дата: ${TODAY_DATE}");
        mdp.addParagraphOfText("Подпись: ____________________");

        Docx4J.save(pkg, path.toFile());
    }

    private Map<String, String> buildVariables(ClaimDocument claimDocument) {
        Map<String, String> vars = new HashMap<>();
        CompanyData recipient = claimDocument.recipient();
        ContractData contract = claimDocument.contract();

        vars.put("RECIPIENT_NAME", safe(recipient == null ? null : recipient.name()));
        vars.put("RECIPIENT_INN", safe(recipient == null ? null : recipient.inn()));
        vars.put("RECIPIENT_ADDRESS", safe(recipient == null ? null : recipient.address()));
        vars.put("APPLICANT_NAME", safe(claimDocument.applicant().fullName()));
        vars.put("APPLICANT_PASSPORT", safe(claimDocument.applicant().passport()));
        vars.put("APPLICANT_ADDRESS", safe(claimDocument.applicant().address()));
        vars.put("APPLICANT_EMAIL", safe(claimDocument.applicant().email()));
        vars.put("APPLICANT_PHONE", safe(claimDocument.applicant().phone()));
        vars.put("CONTRACT_NUMBER", safe(contract.contractNumber()));
        vars.put("CONTRACT_DATE", contract.contractDate() == null ? "не указана" : contract.contractDate().format(DATE_FORMATTER));
        vars.put("LENDER_NAME", safe(contract.lender() == null ? null : contract.lender().name()));
        vars.put("SERVICES_BLOCK", renderServices(contract.additionalServices()));
        vars.put("TOTAL_AMOUNT", formatAmount(contract.totalChargedAmount()));
        vars.put("LEGAL_BASIS_BLOCK", join(claimDocument.legalBasis()));
        vars.put("CLAIM_TEXT", safe(claimDocument.claimText()));
        vars.put("ATTACHMENTS_BLOCK", join(claimDocument.attachments()));
        vars.put("TODAY_DATE", LocalDate.now().format(DATE_FORMATTER));
        return vars;
    }

    private String renderServices(List<ServiceItem> services) {
        if (services == null || services.isEmpty()) {
            return "не обнаружены";
        }
        return services.stream()
                .map(item -> {
                    String amount = item.amount() == null ? "" : " (" + formatAmount(item.amount()) + ")";
                    return safe(item.serviceName()) + amount;
                })
                .collect(Collectors.joining("; "));
    }

    private String join(List<String> values) {
        if (values == null || values.isEmpty()) {
            return "не указано";
        }
        return values.stream()
                .map(this::safe)
                .collect(Collectors.joining("; "));
    }

    private String formatAmount(BigDecimal amount) {
        if (amount == null) {
            return "не указана";
        }
        return amount.setScale(2, RoundingMode.HALF_UP).toPlainString() + " RUB";
    }

    private String safe(String value) {
        return value == null || value.isBlank() ? "не указано" : value.trim();
    }
}
