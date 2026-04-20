package com.helpzaim.refund.documentgeneration.service.impl;

import com.fasterxml.jackson.core.type.TypeReference;
import com.fasterxml.jackson.databind.ObjectMapper;
import com.helpzaim.refund.common.config.StorageProperties;
import com.helpzaim.refund.common.enums.DocumentFormat;
import com.helpzaim.refund.common.enums.DocumentType;
import com.helpzaim.refund.contractanalysis.model.ContractAnalysisResult;
import com.helpzaim.refund.documentgeneration.model.DocumentGenerationOptions;
import com.helpzaim.refund.documentgeneration.model.GeneratedDocumentArtifact;
import com.helpzaim.refund.documentgeneration.service.DocumentGenerationService;
import com.helpzaim.refund.insurance.model.InsuranceDetectionResult;
import com.helpzaim.refund.persistence.entity.CaseEntity;
import com.helpzaim.refund.persistence.entity.UploadedFileEntity;
import org.docx4j.Docx4J;
import org.docx4j.dml.wordprocessingDrawing.Inline;
import org.docx4j.model.datastorage.migration.VariablePrepare;
import org.docx4j.openpackaging.exceptions.Docx4JException;
import org.docx4j.openpackaging.packages.WordprocessingMLPackage;
import org.docx4j.openpackaging.parts.WordprocessingML.BinaryPartAbstractImage;
import org.docx4j.openpackaging.parts.WordprocessingML.MainDocumentPart;
import org.docx4j.wml.ContentAccessor;
import org.docx4j.wml.Drawing;
import org.docx4j.wml.ObjectFactory;
import org.docx4j.wml.P;
import org.docx4j.wml.R;
import org.docx4j.wml.Text;
import org.slf4j.Logger;
import org.slf4j.LoggerFactory;
import org.springframework.stereotype.Service;

import java.io.IOException;
import java.io.InputStream;
import java.io.OutputStream;
import java.math.BigDecimal;
import java.math.RoundingMode;
import java.nio.file.Files;
import java.nio.file.Path;
import java.security.MessageDigest;
import java.security.NoSuchAlgorithmException;
import java.time.LocalDate;
import java.time.format.DateTimeFormatter;
import java.time.format.DateTimeParseException;
import java.util.ArrayList;
import java.util.HashMap;
import java.util.HexFormat;
import java.util.LinkedHashSet;
import java.util.List;
import java.util.Locale;
import java.util.Map;
import java.util.Objects;
import java.util.regex.Matcher;
import java.util.regex.Pattern;

@Service
public class DocumentGenerationServiceImpl implements DocumentGenerationService {

    private static final Logger log = LoggerFactory.getLogger(DocumentGenerationServiceImpl.class);

    private static final DateTimeFormatter DATE_FORMATTER = DateTimeFormatter.ofPattern("dd.MM.yyyy");
    private static final String TEMPLATE_STORAGE_SUBDIR = "_templates";
    private static final String TEMPLATE_CLASSPATH_PREFIX = "templates/";
    private static final String SIGNATURE_MARKER = "__SIGNATURE_IMAGE__";
    private static final String PASSPORT_MARKER = "__PASSPORT_IMAGE__";
    private static final String CONTRACT_COPY_MARKER = "__CONTRACT_COPY_IMAGE__";
    private static final ObjectFactory WML = new ObjectFactory();

    private static final Pattern INN_PATTERN = Pattern.compile("(?iu)\\bИНН\\s*[:№]?\\s*(\\d{10}|\\d{12})\\b");
    private static final Pattern OGRN_PATTERN = Pattern.compile("(?iu)\\bОГРН\\s*[:№]?\\s*(\\d{13}|\\d{15})\\b");
    private static final Pattern COMPANY_ADDRESS_PATTERN = Pattern.compile(
            "(?iu)(?:адрес\\s+места\\s+нахождения|юридическ(?:ий|ого)\\s+адрес|адрес)\\s*[:\\-]\\s*([^\\n.;]{8,240})"
    );
    private static final Pattern BORROWER_NAME_PATTERN_1 = Pattern.compile(
            "(?iu)Гражданин(?:ка)?\\s+России\\s+([А-ЯЁ][а-яё]+\\s+[А-ЯЁ][а-яё]+\\s+[А-ЯЁ][а-яё]+)"
    );
    private static final Pattern BORROWER_NAME_PATTERN_2 = Pattern.compile(
            "(?iu)Я,\\s*([А-ЯЁ][а-яё]+\\s+[А-ЯЁ][а-яё]+\\s+[А-ЯЁ][а-яё]+)"
    );
    private static final Pattern BIRTH_DATE_PATTERN = Pattern.compile(
            "(?iu)(\\d{2}[.\\-/]\\d{2}[.\\-/]\\d{4})\\s*(?:года\\s+рождения|г\\.\\s*рождения|рождения)"
    );
    private static final Pattern PASSPORT_SERIES_NUMBER_PATTERN = Pattern.compile(
            "(?iu)паспорт[^\\d]{0,40}(?:серия\\s*[:№]?\\s*(\\d{2,4}))?[^\\d]{0,30}(?:номер\\s*[:№]?\\s*(\\d{4,8})|(?:(\\d{4})\\s+(\\d{6})))"
    );
    private static final Pattern PHONE_PATTERN = Pattern.compile(
            "(?iu)(?:телефон|мобильного\\s+телефона|моб\\.)\\s*[:\\-]?\\s*\\+?([0-9\\-()\\s]{10,24})"
    );
    private static final Pattern ANY_PHONE_PATTERN = Pattern.compile("(?<!\\d)(?:7|8)?\\d{10}(?!\\d)");
    private static final Pattern BANK_NAME_PATTERN = Pattern.compile(
            "(?iu)(?:наименование\\s+банка|банк)\\s*[:\\-]?\\s*([^\\n.;]{3,160})"
    );
    private static final Pattern BANK_ACCOUNT_PATTERN = Pattern.compile(
            "(?iu)(?:р/?с|расч(?:е|ё)тн(?:ый|ого)?\\s+сч(?:е|ё)т)\\s*[:\\-]?\\s*(\\d{20})"
    );
    private static final Pattern BANK_BIK_PATTERN = Pattern.compile("(?iu)\\bБИК\\s*[:\\-]?\\s*(\\d{9})\\b");
    private static final Pattern SERVICE_WITH_AMOUNT_PATTERN = Pattern.compile(
            "(?iu)(?:подключению\\s+к|тариф(?:ному)?\\s+плану|программе|услуге)\\s*[«\"']?([^\\n\"'»]{3,140})[»\"']?[^\\n.]{0,180}?стоимост(?:ь|и)\\s*(?:составляет)?\\s*([\\d\\s.,]+)\\s*(?:руб|₽)"
    );
    private static final Pattern RAW_AMOUNT_PATTERN = Pattern.compile("(?iu)(\\d+(?:[\\s\\u00A0]\\d{3})*(?:[.,]\\d{1,2})?)");

    private final StorageProperties storageProperties;
    private final ObjectMapper objectMapper;

    public DocumentGenerationServiceImpl(StorageProperties storageProperties, ObjectMapper objectMapper) {
        this.storageProperties = storageProperties;
        this.objectMapper = objectMapper;
    }

    @Override
    public List<GeneratedDocumentArtifact> generate(
            CaseEntity caseEntity,
            ContractAnalysisResult contractAnalysisResult,
            InsuranceDetectionResult insuranceDetectionResult,
            DocumentGenerationOptions options
    ) {
        if (caseEntity == null || caseEntity.getUuid() == null) {
            throw new IllegalArgumentException("Case entity is required for document generation");
        }

        Path caseDir = Path.of(storageProperties.getGeneratedDir())
                .toAbsolutePath()
                .normalize()
                .resolve(caseEntity.getUuid().toString());

        try {
            Files.createDirectories(caseDir);
            List<GeneratedDocumentArtifact> artifacts = new ArrayList<>();
            artifacts.addAll(generateForType(caseDir, DocumentType.REFUND_STATEMENT, caseEntity, contractAnalysisResult, insuranceDetectionResult, options));
            artifacts.addAll(generateForType(caseDir, DocumentType.PRETENSION, caseEntity, contractAnalysisResult, insuranceDetectionResult, options));
            log.info("Document generation completed: caseUuid={}, artifacts={}", caseEntity.getUuid(), artifacts.size());
            return artifacts;
        } catch (IOException | Docx4JException e) {
            throw new IllegalStateException("Failed to generate documents for case " + caseEntity.getUuid(), e);
        }
    }

    private List<GeneratedDocumentArtifact> generateForType(
            Path caseDir,
            DocumentType documentType,
            CaseEntity caseEntity,
            ContractAnalysisResult contract,
            InsuranceDetectionResult insurance,
            DocumentGenerationOptions options
    ) throws IOException, Docx4JException {
        DocumentGenerationOptions safeOptions = options == null ? DocumentGenerationOptions.empty() : options;
        String templateFileName = resolveTemplateFileName(documentType, contract, insurance);
        Path templatePath = ensureTemplateExists(templateFileName, documentType);

        WordprocessingMLPackage filled;
        if (documentType == DocumentType.PRETENSION) {
            ClaimFillData data = extractClaimFillData(caseEntity, contract, insurance, safeOptions);
            filled = loadAndFillClaimTemplate(templatePath, data, safeOptions);
        } else {
            filled = loadAndFillGenericTemplate(templatePath, documentType, contract, insurance, safeOptions);
        }

        String fileBaseName = fileBaseName(documentType);
        Path docxPath = caseDir.resolve(fileBaseName + ".docx");
        Path pdfPath = caseDir.resolve(fileBaseName + ".pdf");

        Docx4J.save(filled, docxPath.toFile());
        try (OutputStream outputStream = Files.newOutputStream(pdfPath)) {
            Docx4J.toPDF(filled, outputStream);
        }

        List<GeneratedDocumentArtifact> artifacts = new ArrayList<>();
        artifacts.add(new GeneratedDocumentArtifact(
                documentType,
                DocumentFormat.DOCX,
                docxPath.toString(),
                checksum(docxPath)
        ));
        artifacts.add(new GeneratedDocumentArtifact(
                documentType,
                DocumentFormat.PDF,
                pdfPath.toString(),
                checksum(pdfPath)
        ));
        return artifacts;
    }

    private WordprocessingMLPackage loadAndFillClaimTemplate(
            Path templatePath,
            ClaimFillData data,
            DocumentGenerationOptions options
    ) throws Docx4JException {
        WordprocessingMLPackage wordPackage = WordprocessingMLPackage.load(templatePath.toFile());
        Map<String, String> variables = buildClaimTemplateVariables(data, options);

        try {
            VariablePrepare.prepare(wordPackage);
            wordPackage.getMainDocumentPart().variableReplace(variables);

            byte[] signatureImage = options.hasSignature() ? options.signaturePng() : null;
            byte[] passportImage = options.hasPassportPhoto() ? options.passportPhotoImage() : null;
            byte[] contractCopyImage = options.hasContractCopyImage() ? options.contractCopyImage() : data.fallbackContractImage();

            if (!replaceMarkerWithImage(wordPackage, SIGNATURE_MARKER, signatureImage, 1L, 2, 4200) && signatureImage != null) {
                appendAttachmentImage(wordPackage, "Подпись", signatureImage, 21L, 22, 4200);
            }
            if (!replaceMarkerWithImage(wordPackage, PASSPORT_MARKER, passportImage, 3L, 4, 5200) && passportImage != null) {
                appendAttachmentImage(wordPackage, "Фото паспорта", passportImage, 31L, 32, 5200);
            }
            if (!replaceMarkerWithImage(wordPackage, CONTRACT_COPY_MARKER, contractCopyImage, 5L, 6, 5200) && contractCopyImage != null) {
                appendAttachmentImage(wordPackage, "Копия договора", contractCopyImage, 41L, 42, 5200);
            }
        } catch (Exception e) {
            throw new IllegalStateException("Failed to apply claim template placeholders: " + templatePath, e);
        }

        return wordPackage;
    }

    private WordprocessingMLPackage loadAndFillGenericTemplate(
            Path templatePath,
            DocumentType documentType,
            ContractAnalysisResult contract,
            InsuranceDetectionResult insurance,
            DocumentGenerationOptions options
    ) throws Docx4JException {
        WordprocessingMLPackage wordPackage = WordprocessingMLPackage.load(templatePath.toFile());
        Map<String, String> variables = buildGenericTemplateVariables(documentType, contract, insurance, options);

        try {
            VariablePrepare.prepare(wordPackage);
            wordPackage.getMainDocumentPart().variableReplace(variables);
            replaceMarkerWithImage(wordPackage, SIGNATURE_MARKER, options.signaturePng(), 11L, 12, 4200);
        } catch (Exception e) {
            throw new IllegalStateException("Failed to replace generic template placeholders: " + templatePath, e);
        }

        return wordPackage;
    }

    private Map<String, String> buildClaimTemplateVariables(ClaimFillData data, DocumentGenerationOptions options) {
        Map<String, String> vars = new HashMap<>();
        vars.put("company_name", safe(data.companyName()));
        vars.put("company_inn", safe(data.companyInn()));
        vars.put("company_ogrn", safe(data.companyOgrn()));
        vars.put("company_address", safe(data.companyAddress()));
        vars.put("borrower_name", safe(data.borrowerName()));
        vars.put("birth_date", safe(data.birthDate()));
        vars.put("passport_series", safe(data.passportSeries()));
        vars.put("passport_number", safe(data.passportNumber()));
        vars.put("phone", safe(data.phone()));
        vars.put("contract_date", safe(data.contractDate()));
        vars.put("contract_number", safe(data.contractNumber()));
        vars.put("services_list", safe(data.servicesList()));
        vars.put("refund_amount", safe(data.refundAmount()));
        vars.put("bank_name", safe(data.bankName()));
        vars.put("bank_account", safe(data.bankAccount()));
        vars.put("bank_bik", safe(data.bankBik()));
        vars.put("borrower_short_name", safe(data.borrowerShortName()));
        vars.put("generated_date", LocalDate.now().format(DATE_FORMATTER));
        vars.put("signer_name", safe(options.signerName()));
        vars.put("signature_image", options.hasSignature() ? SIGNATURE_MARKER : "");
        vars.put("passport_photo", options.hasPassportPhoto() ? PASSPORT_MARKER : "");
        vars.put("contract_copy_image", (options.hasContractCopyImage() || data.fallbackContractImage() != null) ? CONTRACT_COPY_MARKER : "");
        return vars;
    }

    private Map<String, String> buildGenericTemplateVariables(
            DocumentType documentType,
            ContractAnalysisResult contract,
            InsuranceDetectionResult insurance,
            DocumentGenerationOptions options
    ) {
        Map<String, String> vars = new HashMap<>();
        vars.put("DOCUMENT_TITLE", documentType == DocumentType.REFUND_STATEMENT
                ? "Заявление на возврат страховой премии"
                : "Претензия о возврате денежных средств");
        vars.put("GENERATED_DATE", LocalDate.now().format(DATE_FORMATTER));
        vars.put("CONTRACT_NUMBER", safe(contract.contractNumber()));
        vars.put("CONTRACT_DATE", formatDate(contract.contractDate()));
        vars.put("CREDIT_AMOUNT", formatAmount(contract.creditAmount()));
        vars.put("INSURANCE_AMOUNT", formatAmount(insurance.insuranceAmount()));
        vars.put("COMPANY_NAME", safe(contract.companyName()));
        vars.put("INSURANCE_STATUS", insurance.hasInsurance() ? "подтвержден" : "не подтвержден");
        vars.put("INSURANCE_KEYWORDS", insurance.detectedKeywords() == null || insurance.detectedKeywords().isEmpty()
                ? "не обнаружены"
                : String.join(", ", insurance.detectedKeywords()));
        vars.put("SIGNER_NAME", safe(options.signerName()));
        vars.put("SIGNATURE_IMAGE", options.hasSignature() ? SIGNATURE_MARKER : "");
        vars.put("BODY_1", bodyLine1(documentType));
        vars.put("BODY_2", bodyLine2(documentType));
        vars.put("BODY_3", bodyLine3(documentType));
        return vars;
    }

    private ClaimFillData extractClaimFillData(
            CaseEntity caseEntity,
            ContractAnalysisResult contract,
            InsuranceDetectionResult insurance,
            DocumentGenerationOptions options
    ) {
        String rawText = caseEntity.getExtractedText() == null ? "" : caseEntity.getExtractedText();
        Map<String, Object> payload = parsePayloadJson(contract.payloadJson());

        String companyName = firstNonBlank(
                contract.companyName(),
                asString(payload.get("resolvedCompanyName")),
                asString(payload.get("companyName"))
        );
        String companyInn = firstNonBlank(
                asString(payload.get("companyInn")),
                extractFirstGroup(rawText, INN_PATTERN)
        );
        String companyOgrn = firstNonBlank(
                asString(payload.get("companyOgrn")),
                extractFirstGroup(rawText, OGRN_PATTERN)
        );
        String companyAddress = firstNonBlank(
                asString(payload.get("companyAddress")),
                extractFirstGroup(rawText, COMPANY_ADDRESS_PATTERN)
        );

        String borrowerName = firstNonBlank(
                extractFirstGroup(rawText, BORROWER_NAME_PATTERN_1),
                extractFirstGroup(rawText, BORROWER_NAME_PATTERN_2)
        );
        String birthDate = normalizeDate(extractFirstGroup(rawText, BIRTH_DATE_PATTERN));
        String passportSeries = null;
        String passportNumber = null;
        Matcher passportMatcher = PASSPORT_SERIES_NUMBER_PATTERN.matcher(rawText);
        if (passportMatcher.find()) {
            passportSeries = firstNonBlank(passportMatcher.group(1), passportMatcher.group(3));
            passportNumber = firstNonBlank(passportMatcher.group(2), passportMatcher.group(4));
        }

        String phone = normalizePhone(firstNonBlank(
                extractFirstGroup(rawText, PHONE_PATTERN),
                extractFirstGroup(rawText, ANY_PHONE_PATTERN)
        ));

        String bankName = extractFirstGroup(rawText, BANK_NAME_PATTERN);
        String bankAccount = extractFirstGroup(rawText, BANK_ACCOUNT_PATTERN);
        String bankBik = extractFirstGroup(rawText, BANK_BIK_PATTERN);

        String contractDate = normalizeDate(firstNonBlank(
                contract.contractDate() == null ? null : contract.contractDate().format(DATE_FORMATTER),
                asString(payload.get("contractDate"))
        ));
        String contractNumber = firstNonBlank(
                contract.contractNumber(),
                asString(payload.get("contractNumber"))
        );

        List<ServiceAmountItem> services = extractServiceItems(rawText, payload, contract, insurance);
        String servicesList = renderServicesList(services);

        BigDecimal refundAmountValue = firstNonNull(
                insurance.insuranceAmount(),
                contract.insuranceAmount(),
                sumServiceAmounts(services)
        );
        String refundAmount = formatRuble(refundAmountValue);

        String borrowerShortName = toShortName(firstNonBlank(options.signerName(), borrowerName));
        byte[] fallbackContractImage = resolveFallbackContractImage(options, caseEntity.getSourceFile());

        return new ClaimFillData(
                companyName,
                companyInn,
                companyOgrn,
                companyAddress,
                borrowerName,
                birthDate,
                passportSeries,
                passportNumber,
                phone,
                contractDate,
                contractNumber,
                servicesList,
                refundAmount,
                bankName,
                bankAccount,
                bankBik,
                borrowerShortName,
                fallbackContractImage
        );
    }

    private List<ServiceAmountItem> extractServiceItems(
            String rawText,
            Map<String, Object> payload,
            ContractAnalysisResult contract,
            InsuranceDetectionResult insurance
    ) {
        List<ServiceAmountItem> items = new ArrayList<>();
        items.addAll(extractDetectedServicesFromPayload(payload.get("detectedServices")));

        Matcher matcher = SERVICE_WITH_AMOUNT_PATTERN.matcher(rawText);
        while (matcher.find()) {
            String name = normalizeServiceName(matcher.group(1));
            BigDecimal amount = parseAmount(matcher.group(2));
            if (name == null || amount == null || amount.compareTo(BigDecimal.ZERO) <= 0) {
                continue;
            }
            items.add(new ServiceAmountItem(name, amount));
            if (items.size() >= 12) {
                break;
            }
        }

        if (items.isEmpty()) {
            List<String> keywords = extractStringList(payload.get("typicalServices"));
            if (keywords.isEmpty() && insurance.detectedKeywords() != null) {
                keywords = insurance.detectedKeywords();
            }

            BigDecimal amount = firstNonNull(contract.insuranceAmount(), insurance.insuranceAmount());
            if (!keywords.isEmpty()) {
                for (String keyword : keywords) {
                    items.add(new ServiceAmountItem(keyword, amount));
                }
            } else if (amount != null && amount.compareTo(BigDecimal.ZERO) > 0) {
                items.add(new ServiceAmountItem("Дополнительная услуга", amount));
            }
        }

        LinkedHashSet<ServiceAmountItem> unique = new LinkedHashSet<>(items);
        return new ArrayList<>(unique);
    }

    private List<ServiceAmountItem> extractDetectedServicesFromPayload(Object payloadValue) {
        if (!(payloadValue instanceof List<?> payloadList) || payloadList.isEmpty()) {
            return List.of();
        }

        List<ServiceAmountItem> items = new ArrayList<>();
        for (Object item : payloadList) {
            if (!(item instanceof Map<?, ?> row)) {
                continue;
            }

            String serviceName = normalizeServiceName(asString(row.get("name")));
            BigDecimal serviceAmount = parseBigDecimalValue(row.get("amount"));
            if (serviceName == null) {
                continue;
            }
            items.add(new ServiceAmountItem(serviceName, serviceAmount));
        }
        return items;
    }

    private String renderServicesList(List<ServiceAmountItem> services) {
        if (services == null || services.isEmpty()) {
            return "1. Дополнительные платные услуги – сумма уточняется.";
        }
        List<String> lines = new ArrayList<>();
        int index = 1;
        for (ServiceAmountItem item : services) {
            String amountPart = item.amount() == null ? "сумма уточняется" : formatRuble(item.amount());
            lines.add(index + ". " + safe(item.name()) + " – " + amountPart + ".");
            index++;
        }
        return String.join("\n", lines);
    }

    private BigDecimal sumServiceAmounts(List<ServiceAmountItem> services) {
        if (services == null || services.isEmpty()) {
            return null;
        }
        BigDecimal sum = BigDecimal.ZERO;
        boolean hasAmount = false;
        for (ServiceAmountItem item : services) {
            if (item.amount() == null) {
                continue;
            }
            sum = sum.add(item.amount());
            hasAmount = true;
        }
        return hasAmount ? sum : null;
    }

    private Path ensureTemplateExists(String templateFileName, DocumentType documentType) throws IOException, Docx4JException {
        Path templateDir = Path.of(storageProperties.getGeneratedDir())
                .toAbsolutePath()
                .normalize()
                .resolve(TEMPLATE_STORAGE_SUBDIR);
        Files.createDirectories(templateDir);

        Path templatePath = templateDir.resolve(templateFileName);
        if (Files.exists(templatePath)) {
            return templatePath;
        }

        String classpathTemplate = TEMPLATE_CLASSPATH_PREFIX + templateFileName;
        try (InputStream inputStream = Thread.currentThread().getContextClassLoader().getResourceAsStream(classpathTemplate)) {
            if (inputStream != null) {
                Files.copy(inputStream, templatePath);
                log.info("Loaded DOCX template from classpath: {}", classpathTemplate);
                return templatePath;
            }
        }

        log.warn("Template {} not found in classpath, creating fallback template", classpathTemplate);
        createDefaultTemplate(templatePath, documentType);
        return templatePath;
    }

    private void createDefaultTemplate(Path templatePath, DocumentType documentType) throws Docx4JException {
        WordprocessingMLPackage pkg = WordprocessingMLPackage.createPackage();
        MainDocumentPart mdp = pkg.getMainDocumentPart();

        if (documentType == DocumentType.PRETENSION) {
            mdp.addParagraphOfText("${company_name}");
            mdp.addParagraphOfText("ИНН ${company_inn}, ОГРН ${company_ogrn}");
            mdp.addParagraphOfText("${company_address}");
            mdp.addParagraphOfText("");
            mdp.addParagraphOfText("От: ${borrower_name}, ${birth_date}");
            mdp.addParagraphOfText("Паспорт: ${passport_series} ${passport_number}");
            mdp.addParagraphOfText("Телефон: ${phone}");
            mdp.addParagraphOfText("");
            mdp.addStyledParagraphOfText("Heading1", "ПРЕТЕНЗИЯ (ЗАЯВЛЕНИЕ)");
            mdp.addParagraphOfText("По договору № ${contract_number} от ${contract_date}");
            mdp.addParagraphOfText("Навязанные услуги:");
            mdp.addParagraphOfText("${services_list}");
            mdp.addParagraphOfText("Сумма к возврату: ${refund_amount}");
            mdp.addParagraphOfText("Банковские реквизиты: ${bank_name}, счет ${bank_account}, БИК ${bank_bik}");
            mdp.addParagraphOfText("Дата: ${generated_date}");
            mdp.addParagraphOfText("Подпись: ${borrower_short_name}");
            mdp.addParagraphOfText("${signature_image}");
            mdp.addParagraphOfText("Фото паспорта:");
            mdp.addParagraphOfText("${passport_photo}");
            mdp.addParagraphOfText("Копия договора:");
            mdp.addParagraphOfText("${contract_copy_image}");
        } else {
            mdp.addStyledParagraphOfText("Heading1", "${DOCUMENT_TITLE}");
            mdp.addParagraphOfText("Дата составления: ${GENERATED_DATE}");
            mdp.addParagraphOfText("Номер договора: ${CONTRACT_NUMBER}");
            mdp.addParagraphOfText("Дата договора: ${CONTRACT_DATE}");
            mdp.addParagraphOfText("Сумма кредита: ${CREDIT_AMOUNT}");
            mdp.addParagraphOfText("Сумма страховки: ${INSURANCE_AMOUNT}");
            mdp.addParagraphOfText("Компания: ${COMPANY_NAME}");
            mdp.addParagraphOfText("${BODY_1}");
            mdp.addParagraphOfText("${BODY_2}");
            mdp.addParagraphOfText("${BODY_3}");
            mdp.addParagraphOfText("Факт наличия страховки: ${INSURANCE_STATUS}");
            mdp.addParagraphOfText("Обнаруженные признаки: ${INSURANCE_KEYWORDS}");
            mdp.addParagraphOfText("Подпись: ${SIGNATURE_IMAGE}");
            mdp.addParagraphOfText("ФИО: ${SIGNER_NAME}");
        }

        Docx4J.save(pkg, templatePath.toFile());
    }

    private String resolveTemplateFileName(
            DocumentType documentType,
            ContractAnalysisResult contract,
            InsuranceDetectionResult insurance
    ) {
        if (documentType == DocumentType.REFUND_STATEMENT) {
            return "refund_statement_template.docx";
        }

        String recipientType = resolveRecipientType(contract, insurance);
        return switch (recipientType) {
            case "insurer", "insurer_or_mfo" -> "claim_insurer_template.docx";
            case "partner_service", "partner" -> "claim_partner_template.docx";
            default -> "claim_mfo_template.docx";
        };
    }

    private String resolveRecipientType(ContractAnalysisResult contract, InsuranceDetectionResult insurance) {
        Map<String, Object> payload = parsePayloadJson(contract.payloadJson());
        String direct = asString(payload.get("recipient_type"));
        if (direct != null && !direct.isBlank()) {
            return direct;
        }

        Object domain = payload.get("domain");
        if (domain instanceof Map<?, ?> domainMap) {
            String domainType = asString(domainMap.get("recipient_type"));
            if (domainType != null && !domainType.isBlank()) {
                return domainType;
            }
        }

        String company = contract.companyName() == null ? "" : contract.companyName().toLowerCase(Locale.ROOT);
        if (company.contains("страх")) {
            return "insurer";
        }
        if (insurance != null && insurance.hasInsurance() && (company.contains("партнер") || company.contains("партнёр"))) {
            return "partner_service";
        }
        return "mfo";
    }

    private String fileBaseName(DocumentType type) {
        return switch (type) {
            case REFUND_STATEMENT -> "refund_statement";
            case PRETENSION -> "pretenziya";
        };
    }

    private String bodyLine1(DocumentType type) {
        return type == DocumentType.REFUND_STATEMENT
                ? "Прошу вернуть уплаченную страховую премию по договору страхования."
                : "Настоящей претензией требую возврата денежных средств за навязанную услугу страхования.";
    }

    private String bodyLine2(DocumentType type) {
        return type == DocumentType.REFUND_STATEMENT
                ? "Основание: отказ от дополнительной услуги в установленный законом срок."
                : "Требую возврат в добровольном порядке в предусмотренный законом срок.";
    }

    private String bodyLine3(DocumentType type) {
        return type == DocumentType.REFUND_STATEMENT
                ? "Прошу перечислить средства по реквизитам заявителя."
                : "В случае отказа оставляю за собой право обращения в Банк России и суд.";
    }

    private boolean replaceMarkerWithImage(
            WordprocessingMLPackage wordPackage,
            String marker,
            byte[] imageBytes,
            long docPrId,
            int cNvPrId,
            int width
    ) throws Exception {
        if (imageBytes == null || imageBytes.length == 0) {
            return false;
        }

        MainDocumentPart mainDocumentPart = wordPackage.getMainDocumentPart();
        List<Text> texts = findAllTextNodes(mainDocumentPart);
        for (Text textNode : texts) {
            String value = textNode.getValue();
            if (value == null || !value.contains(marker)) {
                continue;
            }

            BinaryPartAbstractImage imagePart = BinaryPartAbstractImage.createImagePart(wordPackage, imageBytes);
            Inline inline = imagePart.createImageInline(marker, marker, docPrId, cNvPrId, false, width);
            textNode.setValue(value.replace(marker, ""));

            Object parent = textNode.getParent();
            if (parent instanceof R run) {
                run.getContent().add(createDrawing(inline));
                return true;
            }
        }

        return false;
    }

    private void appendAttachmentImage(
            WordprocessingMLPackage wordPackage,
            String title,
            byte[] imageBytes,
            long docPrId,
            int cNvPrId,
            int width
    ) throws Exception {
        if (imageBytes == null || imageBytes.length == 0) {
            return;
        }

        MainDocumentPart mdp = wordPackage.getMainDocumentPart();
        mdp.addParagraphOfText("");
        mdp.addParagraphOfText(title);

        BinaryPartAbstractImage imagePart = BinaryPartAbstractImage.createImagePart(wordPackage, imageBytes);
        Inline inline = imagePart.createImageInline(title, title, docPrId, cNvPrId, false, width);
        P paragraph = WML.createP();
        R run = WML.createR();
        run.getContent().add(createDrawing(inline));
        paragraph.getContent().add(run);
        mdp.addObject(paragraph);
    }

    private Drawing createDrawing(Inline inline) {
        Drawing drawing = WML.createDrawing();
        drawing.getAnchorOrInline().add(inline);
        return drawing;
    }

    private List<Text> findAllTextNodes(Object root) {
        List<Text> result = new ArrayList<>();
        collectTextNodes(root, result);
        return result;
    }

    private void collectTextNodes(Object node, List<Text> target) {
        if (node == null) {
            return;
        }
        if (node instanceof Text text) {
            target.add(text);
            return;
        }
        if (node instanceof ContentAccessor accessor) {
            for (Object content : accessor.getContent()) {
                collectTextNodes(content, target);
            }
        }
    }

    private byte[] resolveFallbackContractImage(DocumentGenerationOptions options, UploadedFileEntity sourceFile) {
        if (options.hasContractCopyImage()) {
            return options.contractCopyImage();
        }
        if (sourceFile == null || sourceFile.getStoragePath() == null || sourceFile.getMimeType() == null) {
            return null;
        }
        String mimeType = sourceFile.getMimeType().toLowerCase(Locale.ROOT);
        if (!mimeType.startsWith("image/")) {
            return null;
        }

        Path path = Path.of(sourceFile.getStoragePath()).toAbsolutePath().normalize();
        if (!Files.exists(path)) {
            return null;
        }
        try {
            byte[] bytes = Files.readAllBytes(path);
            if (bytes.length == 0 || bytes.length > 8_000_000) {
                return null;
            }
            return bytes;
        } catch (IOException ex) {
            log.warn("Cannot read fallback contract image from {}", path, ex);
            return null;
        }
    }

    private Map<String, Object> parsePayloadJson(String payloadJson) {
        if (payloadJson == null || payloadJson.isBlank()) {
            return Map.of();
        }
        try {
            return objectMapper.readValue(payloadJson, new TypeReference<>() {
            });
        } catch (Exception ex) {
            log.debug("Cannot parse analysis payload JSON for claim template", ex);
            return Map.of();
        }
    }

    private List<String> extractStringList(Object value) {
        if (!(value instanceof List<?> list)) {
            return List.of();
        }
        List<String> result = new ArrayList<>();
        for (Object item : list) {
            if (item instanceof String s && !s.isBlank()) {
                result.add(s.trim());
            }
        }
        return result;
    }

    private String normalizeServiceName(String raw) {
        if (raw == null || raw.isBlank()) {
            return null;
        }
        String normalized = raw
                .replace('\n', ' ')
                .replace('\r', ' ')
                .replaceAll("\\s+", " ")
                .replaceAll("(?iu)^услуге?\\s+по\\s+", "")
                .replaceAll("(?iu)^подключению\\s+к\\s+", "")
                .replaceAll("(?iu)^программе\\s+", "")
                .replaceAll("(?iu)^тариф(?:ному)?\\s+плану\\s+", "")
                .replaceAll("^[\"'«»]+|[\"'«»]+$", "")
                .trim();
        if (normalized.length() > 140) {
            normalized = normalized.substring(0, 140).trim();
        }
        return normalized.isBlank() ? null : normalized;
    }

    private String extractFirstGroup(String text, Pattern pattern) {
        if (text == null || text.isBlank()) {
            return null;
        }
        Matcher matcher = pattern.matcher(text);
        if (!matcher.find()) {
            return null;
        }
        return firstNonBlank(matcher.group(1));
    }

    private String normalizeDate(String rawDate) {
        if (rawDate == null || rawDate.isBlank()) {
            return null;
        }
        String candidate = rawDate.trim().replace('/', '.').replace('-', '.');
        if (candidate.matches("\\d{2}\\.\\d{2}\\.\\d{4}")) {
            return candidate;
        }
        if (candidate.matches("\\d{4}-\\d{2}-\\d{2}")) {
            try {
                return LocalDate.parse(candidate).format(DATE_FORMATTER);
            } catch (DateTimeParseException ignored) {
                return candidate;
            }
        }
        return candidate;
    }

    private String normalizePhone(String rawPhone) {
        if (rawPhone == null || rawPhone.isBlank()) {
            return null;
        }
        String digits = rawPhone.replaceAll("\\D", "");
        if (digits.length() == 10) {
            return "+7" + digits;
        }
        if (digits.length() == 11 && (digits.startsWith("7") || digits.startsWith("8"))) {
            return "+7" + digits.substring(1);
        }
        return rawPhone.trim();
    }

    private BigDecimal parseAmount(String raw) {
        if (raw == null || raw.isBlank()) {
            return null;
        }
        Matcher matcher = RAW_AMOUNT_PATTERN.matcher(raw.replace('\u00A0', ' '));
        if (!matcher.find()) {
            return null;
        }
        String value = matcher.group(1)
                .replace(" ", "")
                .replace("\u00A0", "")
                .replace(',', '.');
        try {
            return new BigDecimal(value).setScale(2, RoundingMode.HALF_UP);
        } catch (NumberFormatException ex) {
            return null;
        }
    }

    private BigDecimal parseBigDecimalValue(Object value) {
        if (value == null) {
            return null;
        }
        if (value instanceof BigDecimal decimal) {
            return decimal.setScale(2, RoundingMode.HALF_UP);
        }
        if (value instanceof Number number) {
            return BigDecimal.valueOf(number.doubleValue()).setScale(2, RoundingMode.HALF_UP);
        }
        return parseAmount(String.valueOf(value));
    }

    private String toShortName(String fullName) {
        if (fullName == null || fullName.isBlank()) {
            return null;
        }
        String[] parts = fullName.trim().split("\\s+");
        if (parts.length < 2) {
            return fullName.trim();
        }
        StringBuilder sb = new StringBuilder(parts[0]);
        sb.append(' ');
        if (parts[1].length() > 0) {
            sb.append(parts[1].charAt(0)).append('.');
        }
        if (parts.length > 2 && parts[2].length() > 0) {
            sb.append(parts[2].charAt(0)).append('.');
        }
        return sb.toString();
    }

    private String formatDate(LocalDate date) {
        return date == null ? "не указана" : date.format(DATE_FORMATTER);
    }

    private String formatAmount(BigDecimal amount) {
        if (amount == null) {
            return "не указана";
        }
        return amount.setScale(2, RoundingMode.HALF_UP).toPlainString() + " RUB";
    }

    private String formatRuble(BigDecimal amount) {
        if (amount == null) {
            return "не указано";
        }
        BigDecimal normalized = amount.setScale(2, RoundingMode.HALF_UP);
        if (normalized.remainder(BigDecimal.ONE).compareTo(BigDecimal.ZERO) == 0) {
            return normalized.setScale(0, RoundingMode.HALF_UP).toPlainString() + " руб.";
        }
        return normalized.toPlainString().replace('.', ',') + " руб.";
    }

    private String asString(Object value) {
        if (value == null) {
            return null;
        }
        if (value instanceof String s) {
            String trimmed = s.trim();
            return trimmed.isEmpty() ? null : trimmed;
        }
        String stringValue = String.valueOf(value).trim();
        return stringValue.isEmpty() ? null : stringValue;
    }

    private String firstNonBlank(String... values) {
        if (values == null) {
            return null;
        }
        for (String value : values) {
            if (value != null && !value.isBlank()) {
                return value.trim();
            }
        }
        return null;
    }

    @SafeVarargs
    private <T> T firstNonNull(T... values) {
        if (values == null) {
            return null;
        }
        for (T value : values) {
            if (value != null) {
                return value;
            }
        }
        return null;
    }

    private String safe(String value) {
        return value == null || value.isBlank() ? "не указано" : value.trim();
    }

    private String checksum(Path path) {
        try {
            MessageDigest digest = MessageDigest.getInstance("SHA-256");
            byte[] content = Files.readAllBytes(path);
            return HexFormat.of().formatHex(digest.digest(content));
        } catch (NoSuchAlgorithmException | IOException e) {
            log.warn("Cannot calculate checksum for {}", path, e);
            return "";
        }
    }

    private record ServiceAmountItem(String name, BigDecimal amount) {
        @Override
        public boolean equals(Object o) {
            if (this == o) {
                return true;
            }
            if (!(o instanceof ServiceAmountItem that)) {
                return false;
            }
            return Objects.equals(name == null ? null : name.toLowerCase(Locale.ROOT), that.name == null ? null : that.name.toLowerCase(Locale.ROOT))
                    && Objects.equals(amount, that.amount);
        }

        @Override
        public int hashCode() {
            return Objects.hash(name == null ? null : name.toLowerCase(Locale.ROOT), amount);
        }
    }

    private record ClaimFillData(
            String companyName,
            String companyInn,
            String companyOgrn,
            String companyAddress,
            String borrowerName,
            String birthDate,
            String passportSeries,
            String passportNumber,
            String phone,
            String contractDate,
            String contractNumber,
            String servicesList,
            String refundAmount,
            String bankName,
            String bankAccount,
            String bankBik,
            String borrowerShortName,
            byte[] fallbackContractImage
    ) {
    }
}
