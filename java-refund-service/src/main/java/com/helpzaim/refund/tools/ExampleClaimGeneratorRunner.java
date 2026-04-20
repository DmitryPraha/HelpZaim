package com.helpzaim.refund.tools;

import com.helpzaim.refund.common.enums.CompanyType;
import com.helpzaim.refund.contractanalysis.model.structured.ClaimDocument;
import com.helpzaim.refund.contractanalysis.model.structured.CompanyData;
import com.helpzaim.refund.contractanalysis.rules.ContractRuleEngine;
import com.helpzaim.refund.contractanalysis.service.CompanyResolver;
import com.helpzaim.refund.contractanalysis.service.UniversalContractExtractor;
import com.helpzaim.refund.contractanalysis.service.impl.CoolingPeriodCalculatorImpl;
import com.helpzaim.refund.contractanalysis.service.impl.UniversalContractExtractorImpl;
import com.helpzaim.refund.documentgeneration.model.GeneratedClaimArtifact;
import com.helpzaim.refund.documentgeneration.service.ClaimTemplateDocumentService;
import com.helpzaim.refund.documentgeneration.service.impl.ClaimTemplateDocumentServiceImpl;
import com.helpzaim.refund.persistence.entity.UploadedFileEntity;
import com.helpzaim.refund.textextraction.model.ExtractionResult;
import com.helpzaim.refund.textextraction.service.OcrService;
import com.helpzaim.refund.textextraction.service.TextExtractionService;
import com.helpzaim.refund.textextraction.service.impl.OcrServiceImpl;
import com.helpzaim.refund.textextraction.service.impl.TextExtractionServiceImpl;

import java.nio.file.Files;
import java.nio.file.Path;
import java.util.List;
import java.util.Locale;
import java.util.Optional;

public final class ExampleClaimGeneratorRunner {

    private ExampleClaimGeneratorRunner() {
    }

    public static void main(String[] args) throws Exception {
        if (args.length == 0) {
            throw new IllegalArgumentException("Usage: ExampleClaimGeneratorRunner <contract-file> [output-dir]");
        }

        Path contractFile = Path.of(args[0]);
        if (!Files.exists(contractFile)) {
            throw new IllegalArgumentException("Contract file not found: " + contractFile);
        }
        Path outputDir = args.length >= 2
                ? Path.of(args[1])
                : Path.of("/tmp/helpzaim_generated_claim_example");

        UploadedFileEntity uploadedFileEntity = new UploadedFileEntity();
        uploadedFileEntity.setStoragePath(contractFile.toString());
        uploadedFileEntity.setMimeType(detectMime(contractFile));

        OcrService ocrService = new OcrServiceImpl();
        TextExtractionService extractionService = new TextExtractionServiceImpl(ocrService);
        ExtractionResult extractionResult = extractionService.extract(uploadedFileEntity);

        CompanyResolver resolver = new StaticCompanyResolver();
        UniversalContractExtractor extractor = new UniversalContractExtractorImpl(
                new ContractRuleEngine(),
                resolver,
                new CoolingPeriodCalculatorImpl()
        );
        ClaimDocument claimDocument = extractor.extractClaimDocument(extractionResult.rawText());

        ClaimTemplateDocumentService documentService = new ClaimTemplateDocumentServiceImpl();
        GeneratedClaimArtifact artifact = documentService.generateClaim(claimDocument, outputDir);

        System.out.println("Generated claim DOCX: " + artifact.docxPath());
        System.out.println("Generated claim PDF: " + artifact.pdfPath());
        System.out.println("Recipient: " + (claimDocument.recipient() == null ? null : claimDocument.recipient().name()));
        System.out.println("Contract number: " + claimDocument.contract().contractNumber());
    }

    private static String detectMime(Path file) {
        String name = file.toString().toLowerCase(Locale.ROOT);
        if (name.endsWith(".pdf")) {
            return "application/pdf";
        }
        if (name.endsWith(".docx")) {
            return "application/vnd.openxmlformats-officedocument.wordprocessingml.document";
        }
        if (name.endsWith(".rtf")) {
            return "application/rtf";
        }
        if (name.endsWith(".png")) {
            return "image/png";
        }
        if (name.endsWith(".jpg") || name.endsWith(".jpeg")) {
            return "image/jpeg";
        }
        return "application/octet-stream";
    }

        private static final class StaticCompanyResolver implements CompanyResolver {
            private static final List<CompanyData> KNOWN = List.of(
                new CompanyData("ООО МКК «Академическая»", "5407973316", "г. Новосибирск, ул. Коммунистическая, д. 50", "web-zaim.ru", CompanyType.MFO),
                new CompanyData("ООО «Альфа Партнер»", "5407965273", "г. Новосибирск, ул. Фрунзе, д. 88", null, CompanyType.AGENT),
                new CompanyData("САО «ВСК»", "7710026574", "г. Москва, ул. Островная, д. 4", "vsk.ru", CompanyType.INSURER)
        );

        @Override
        public Optional<CompanyData> resolveByDomain(String domain) {
            if (domain == null || domain.isBlank()) {
                return Optional.empty();
            }
            String normalized = normalize(domain);
            return KNOWN.stream()
                    .filter(item -> normalize(item.name()).contains(normalized) || normalized.contains(normalize(item.name())))
                    .findFirst();
        }

        @Override
        public Optional<CompanyData> resolveByInn(String inn) {
            if (inn == null) {
                return Optional.empty();
            }
            return KNOWN.stream().filter(item -> inn.equals(item.inn())).findFirst();
        }

        @Override
        public Optional<CompanyData> resolveByName(String name, CompanyType preferredType) {
            if (name == null || name.isBlank()) {
                return Optional.empty();
            }
            String normalized = normalize(name);
            return KNOWN.stream()
                    .filter(item -> preferredType == null || item.type() == preferredType)
                    .filter(item -> normalize(item.name()).contains(normalized) || normalized.contains(normalize(item.name())))
                    .findFirst();
        }

        @Override
        public CompanyData fallback(String name, String inn, CompanyType type) {
            return new CompanyData(name, inn, null, null, type);
        }

        private String normalize(String value) {
            return value.toLowerCase(Locale.ROOT)
                    .replace('«', ' ')
                    .replace('»', ' ')
                    .replace('"', ' ')
                    .replaceAll("[^\\p{L}\\d\\s]+", " ")
                    .replaceAll("\\s+", " ")
                    .trim();
        }
    }
}
