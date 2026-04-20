package com.helpzaim.refund.knowledge.service.impl;

import com.helpzaim.refund.common.util.DomainNormalizer;
import com.helpzaim.refund.knowledge.model.MfoKnowledgeImportResult;
import com.helpzaim.refund.knowledge.service.MfoKnowledgeImportService;
import com.helpzaim.refund.knowledge.service.RefundStatisticsService;
import com.helpzaim.refund.persistence.entity.MfoCompanyEntity;
import com.helpzaim.refund.persistence.repository.MfoCompanyRepository;
import org.apache.poi.ss.usermodel.Cell;
import org.apache.poi.ss.usermodel.DataFormatter;
import org.apache.poi.ss.usermodel.Row;
import org.apache.poi.ss.usermodel.Sheet;
import org.apache.poi.ss.usermodel.Workbook;
import org.apache.poi.ss.usermodel.WorkbookFactory;
import org.slf4j.Logger;
import org.slf4j.LoggerFactory;
import org.springframework.stereotype.Service;
import org.springframework.transaction.annotation.Transactional;
import org.springframework.web.multipart.MultipartFile;

import java.io.IOException;
import java.io.InputStream;
import java.math.BigDecimal;
import java.math.RoundingMode;
import java.util.ArrayList;
import java.util.LinkedHashSet;
import java.util.List;
import java.util.Locale;
import java.util.Set;
import java.util.regex.Matcher;
import java.util.regex.Pattern;

@Service
public class MfoKnowledgeImportServiceImpl implements MfoKnowledgeImportService {

    private static final Logger log = LoggerFactory.getLogger(MfoKnowledgeImportServiceImpl.class);

    private static final Pattern NUMBER_PATTERN = Pattern.compile("(?iu)(\\d+(?:[.,]\\d+)?)(\\s*[kк])?");
    private static final List<String> DOMAIN_HEADERS = List.of("сайт", "домен", "domain", "site");
    private static final List<String> LOAN_HEADERS = List.of("оплачено", "сумма займа", "займ", "loan");
    private static final List<String> INSURANCE_HEADERS = List.of("страхов", "insurance");
    private static final List<String> SUCCESS_HEADERS = List.of("пришли", "возврат", "успех", "success");
    private static final List<String> NAME_HEADERS = List.of("название", "компания", "мфо");
    private static final List<String> INN_HEADERS = List.of("инн");

    private final MfoCompanyRepository mfoCompanyRepository;
    private final RefundStatisticsService refundStatisticsService;

    public MfoKnowledgeImportServiceImpl(
            MfoCompanyRepository mfoCompanyRepository,
            RefundStatisticsService refundStatisticsService
    ) {
        this.mfoCompanyRepository = mfoCompanyRepository;
        this.refundStatisticsService = refundStatisticsService;
    }

    @Override
    @Transactional
    public MfoKnowledgeImportResult importExcel(MultipartFile file) {
        if (file == null || file.isEmpty()) {
            throw new IllegalArgumentException("Excel file is required");
        }

        String sourceFile = file.getOriginalFilename() == null ? "knowledge.xlsx" : file.getOriginalFilename();
        mfoCompanyRepository.deleteAllBySourceFile(sourceFile);

        int processedRows = 0;
        int importedRows = 0;
        int skippedRows = 0;
        Set<String> domains = new LinkedHashSet<>();

        try (InputStream inputStream = file.getInputStream();
             Workbook workbook = WorkbookFactory.create(inputStream)) {
            Sheet sheet = workbook.getSheetAt(0);
            if (sheet == null || sheet.getPhysicalNumberOfRows() == 0) {
                throw new IllegalArgumentException("Excel sheet is empty");
            }

            HeaderMapping mapping = resolveHeaders(sheet);
            DataFormatter formatter = new DataFormatter(Locale.forLanguageTag("ru-RU"));

            for (int rowIndex = mapping.headerRowIndex() + 1; rowIndex <= sheet.getLastRowNum(); rowIndex++) {
                Row row = sheet.getRow(rowIndex);
                if (row == null) {
                    continue;
                }

                processedRows++;
                String domainRaw = cellString(row.getCell(mapping.domainColumn()), formatter);
                String domain = DomainNormalizer.normalize(domainRaw);
                if (domain == null) {
                    skippedRows++;
                    continue;
                }

                String companyName = mapping.nameColumn() >= 0
                        ? normalizeName(cellString(row.getCell(mapping.nameColumn()), formatter))
                        : deriveNameFromDomain(domain);
                String inn = mapping.innColumn() >= 0
                        ? normalizeInn(cellString(row.getCell(mapping.innColumn()), formatter))
                        : null;

                String loanRaw = mapping.loanColumn() >= 0
                        ? cellString(row.getCell(mapping.loanColumn()), formatter)
                        : null;
                String insuranceRaw = mapping.insuranceColumn() >= 0
                        ? cellString(row.getCell(mapping.insuranceColumn()), formatter)
                        : null;
                String successRaw = mapping.successColumn() >= 0
                        ? cellString(row.getCell(mapping.successColumn()), formatter)
                        : null;

                BigDecimal loan = extractLoanAmount(loanRaw);
                BigDecimal insurance = extractInsuranceAmount(insuranceRaw);
                Boolean success = parseSuccess(successRaw);

                MfoCompanyEntity entity = new MfoCompanyEntity();
                entity.setCompanyDomain(domain);
                entity.setCompanyName(companyName);
                entity.setNormalizedName(normalizeName(companyName));
                entity.setInn(inn);
                entity.setLoanAmount(loan);
                entity.setInsuranceAmount(insurance);
                entity.setRefundSuccess(success);
                entity.setSourceFile(sourceFile);
                mfoCompanyRepository.save(entity);

                domains.add(domain);
                importedRows++;
            }
        } catch (IOException e) {
            throw new IllegalStateException("Cannot read Excel file: " + sourceFile, e);
        }

        int updatedStats = refundStatisticsService.rebuildForDomains(domains);
        List<String> affectedDomains = new ArrayList<>(domains);
        log.info(
                "MFO knowledge import completed: sourceFile={}, processedRows={}, importedRows={}, skippedRows={}, updatedStats={}, domains={}",
                sourceFile,
                processedRows,
                importedRows,
                skippedRows,
                updatedStats,
                affectedDomains.size()
        );

        return new MfoKnowledgeImportResult(
                sourceFile,
                processedRows,
                importedRows,
                skippedRows,
                updatedStats,
                affectedDomains
        );
    }

    private HeaderMapping resolveHeaders(Sheet sheet) {
        DataFormatter formatter = new DataFormatter(Locale.forLanguageTag("ru-RU"));
        for (int rowIndex = 0; rowIndex <= Math.min(sheet.getLastRowNum(), 10); rowIndex++) {
            Row row = sheet.getRow(rowIndex);
            if (row == null) {
                continue;
            }
            HeaderMapping mapping = parseHeaderRow(row, formatter, rowIndex);
            if (mapping.domainColumn() >= 0) {
                return mapping;
            }
        }
        throw new IllegalArgumentException("Header row with domain column not found");
    }

    private HeaderMapping parseHeaderRow(Row row, DataFormatter formatter, int rowIndex) {
        int domainColumn = -1;
        int loanColumn = -1;
        int insuranceColumn = -1;
        int successColumn = -1;
        int nameColumn = -1;
        int innColumn = -1;

        for (Cell cell : row) {
            String normalized = normalizeHeader(cellString(cell, formatter));
            if (normalized.isBlank()) {
                continue;
            }
            if (domainColumn < 0 && containsAny(normalized, DOMAIN_HEADERS)) {
                domainColumn = cell.getColumnIndex();
                continue;
            }
            if (loanColumn < 0 && containsAny(normalized, LOAN_HEADERS)) {
                loanColumn = cell.getColumnIndex();
                continue;
            }
            if (insuranceColumn < 0 && containsAny(normalized, INSURANCE_HEADERS)) {
                insuranceColumn = cell.getColumnIndex();
                continue;
            }
            if (successColumn < 0 && containsAny(normalized, SUCCESS_HEADERS)) {
                successColumn = cell.getColumnIndex();
                continue;
            }
            if (nameColumn < 0 && containsAny(normalized, NAME_HEADERS)) {
                nameColumn = cell.getColumnIndex();
                continue;
            }
            if (innColumn < 0 && containsAny(normalized, INN_HEADERS)) {
                innColumn = cell.getColumnIndex();
            }
        }

        return new HeaderMapping(rowIndex, domainColumn, loanColumn, insuranceColumn, successColumn, nameColumn, innColumn);
    }

    private String cellString(Cell cell, DataFormatter formatter) {
        if (cell == null) {
            return "";
        }
        return formatter.formatCellValue(cell).trim();
    }

    private String normalizeHeader(String value) {
        return value.toLowerCase(Locale.ROOT)
                .replace('\u00A0', ' ')
                .replaceAll("[^\\p{L}\\d\\s]+", " ")
                .replaceAll("\\s+", " ")
                .trim();
    }

    private boolean containsAny(String value, List<String> markers) {
        for (String marker : markers) {
            if (value.contains(marker)) {
                return true;
            }
        }
        return false;
    }

    private String normalizeName(String value) {
        if (value == null || value.isBlank()) {
            return null;
        }
        return value
                .replaceAll("\\s+", " ")
                .trim();
    }

    private String deriveNameFromDomain(String domain) {
        if (domain == null) {
            return null;
        }
        String[] parts = domain.split("\\.");
        if (parts.length == 0) {
            return domain;
        }
        String base = parts[0];
        return base.isBlank() ? domain : base;
    }

    private String normalizeInn(String value) {
        if (value == null || value.isBlank()) {
            return null;
        }
        String digits = value.replaceAll("\\D", "");
        if (digits.length() == 10 || digits.length() == 12) {
            return digits;
        }
        return null;
    }

    private BigDecimal extractLoanAmount(String raw) {
        List<BigDecimal> values = extractNumberValues(raw);
        if (values.isEmpty()) {
            return null;
        }
        BigDecimal amount = values.get(0);
        String source = raw == null ? "" : raw.toLowerCase(Locale.ROOT).replace(" ", "");
        if (amount.compareTo(BigDecimal.valueOf(200)) <= 0 && source.matches("^\\d+(?:[.,]0+)?$")) {
            amount = amount.multiply(BigDecimal.valueOf(1000));
        }
        return amount.setScale(2, RoundingMode.HALF_UP);
    }

    private BigDecimal extractInsuranceAmount(String raw) {
        List<BigDecimal> values = extractNumberValues(raw);
        if (values.isEmpty()) {
            return BigDecimal.ZERO.setScale(2, RoundingMode.HALF_UP);
        }
        BigDecimal sum = BigDecimal.ZERO;
        for (BigDecimal value : values) {
            sum = sum.add(value);
        }
        return sum.setScale(2, RoundingMode.HALF_UP);
    }

    private List<BigDecimal> extractNumberValues(String raw) {
        if (raw == null || raw.isBlank()) {
            return List.of();
        }
        String compact = raw
                .toLowerCase(Locale.ROOT)
                .replace('\u00A0', ' ')
                .replace(" ", "");

        List<BigDecimal> values = new ArrayList<>();
        Matcher matcher = NUMBER_PATTERN.matcher(compact);
        while (matcher.find()) {
            String numberPart = matcher.group(1);
            String suffix = matcher.group(2);
            BigDecimal value = parseDecimal(numberPart);
            if (value == null) {
                continue;
            }
            if (suffix != null && !suffix.isBlank()) {
                value = value.multiply(BigDecimal.valueOf(1000));
            }
            if (value.compareTo(BigDecimal.ZERO) > 0) {
                values.add(value);
            }
        }
        return values;
    }

    private BigDecimal parseDecimal(String value) {
        if (value == null || value.isBlank()) {
            return null;
        }
        String normalized = value.replace(',', '.');
        try {
            return new BigDecimal(normalized);
        } catch (NumberFormatException ex) {
            return null;
        }
    }

    private Boolean parseSuccess(String raw) {
        if (raw == null || raw.isBlank()) {
            return null;
        }
        String value = raw.toLowerCase(Locale.ROOT).trim();
        if (value.contains("✅") || value.contains("приш") || value.contains("возврат") || value.contains("да")) {
            return true;
        }
        if (value.contains("❌") || value.contains("нет") || value.contains("не приш")) {
            return false;
        }
        return null;
    }

    private record HeaderMapping(
            int headerRowIndex,
            int domainColumn,
            int loanColumn,
            int insuranceColumn,
            int successColumn,
            int nameColumn,
            int innColumn
    ) {
    }
}
