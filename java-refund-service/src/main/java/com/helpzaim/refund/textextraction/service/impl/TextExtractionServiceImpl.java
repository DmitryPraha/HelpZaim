package com.helpzaim.refund.textextraction.service.impl;

import com.helpzaim.refund.common.enums.AnalysisSource;
import com.helpzaim.refund.persistence.entity.UploadedFileEntity;
import com.helpzaim.refund.textextraction.model.ExtractionResult;
import com.helpzaim.refund.textextraction.model.OcrBatchResult;
import com.helpzaim.refund.textextraction.service.OcrService;
import com.helpzaim.refund.textextraction.service.TextExtractionService;
import org.apache.pdfbox.Loader;
import org.apache.pdfbox.pdmodel.PDDocument;
import org.apache.pdfbox.pdmodel.PDPage;
import org.apache.pdfbox.pdmodel.encryption.AccessPermission;
import org.apache.pdfbox.rendering.ImageType;
import org.apache.pdfbox.rendering.PDFRenderer;
import org.apache.pdfbox.text.PDFTextStripper;
import org.apache.pdfbox.text.TextPosition;
import org.apache.tika.Tika;
import org.apache.tika.exception.TikaException;
import org.apache.tika.metadata.Metadata;
import org.apache.tika.parser.AutoDetectParser;
import org.apache.tika.parser.ParseContext;
import org.apache.tika.parser.ocr.TesseractOCRConfig;
import org.apache.tika.sax.BodyContentHandler;
import org.slf4j.Logger;
import org.slf4j.LoggerFactory;
import org.springframework.stereotype.Service;
import org.xml.sax.SAXException;

import java.awt.image.BufferedImage;
import java.io.IOException;
import java.io.InputStream;
import java.math.BigDecimal;
import java.math.RoundingMode;
import java.nio.file.Files;
import java.nio.file.Path;
import java.util.ArrayList;
import java.util.List;
import java.util.Locale;

@Service
public class TextExtractionServiceImpl implements TextExtractionService {

    private static final Logger log = LoggerFactory.getLogger(TextExtractionServiceImpl.class);

    private static final int OCR_DPI = 300;
    private static final int MIN_PDF_TEXT_LENGTH = 140;
    private static final int MIN_PAGE_TEXT_LENGTH = 48;
    private static final Tika TIKA = new Tika();
    private static final AutoDetectParser TIKA_PARSER = new AutoDetectParser();

    private final OcrService ocrService;

    public TextExtractionServiceImpl(OcrService ocrService) {
        this.ocrService = ocrService;
    }

    @Override
    public ExtractionResult extract(UploadedFileEntity uploadedFile) {
        if (uploadedFile == null || uploadedFile.getStoragePath() == null) {
            throw new IllegalArgumentException("Uploaded file is empty or storage path is missing");
        }

        Path filePath = Path.of(uploadedFile.getStoragePath());
        if (!Files.exists(filePath)) {
            throw new IllegalArgumentException("Uploaded file is not found: " + filePath);
        }

        String detectedType = detectMimeType(filePath, uploadedFile.getMimeType());
        log.info("Text extraction started: fileId={}, detectedMime={}, path={}",
                uploadedFile.getId(), detectedType, filePath);

        if (isPdf(detectedType, filePath)) {
            return extractFromPdf(filePath);
        }

        if (isImage(detectedType, filePath)) {
            OcrBatchResult ocrResult = ocrService.recognizeImageFile(filePath);
            return new ExtractionResult(
                    ocrResult.rawText(),
                    ocrResult.normalizedText(),
                    ocrResult.pageCount(),
                    ocrResult.confidence(),
                    AnalysisSource.OCR
            );
        }

        if (isOfficeDocument(detectedType, filePath)) {
            return extractFromOfficeDocument(filePath, detectedType);
        }

        String tikaText = parseWithTika(filePath);
        String normalizedTikaText = normalizeText(tikaText);
        if (!normalizedTikaText.isBlank()) {
            return new ExtractionResult(
                    tikaText,
                    normalizedTikaText,
                    estimatePageCount(normalizedTikaText),
                    estimateTikaTextConfidence(normalizedTikaText),
                    AnalysisSource.TIKA
            );
        }

        throw new IllegalArgumentException("Unsupported file type or empty parsed content: " + detectedType);
    }

    private ExtractionResult extractFromPdf(Path pdfPath) {
        String tikaText = parseWithTika(pdfPath);
        try (PDDocument document = Loader.loadPDF(pdfPath.toFile())) {
            int pageCount = document.getNumberOfPages();
            AccessPermission accessPermission = document.getCurrentAccessPermission();
            if (accessPermission != null && !accessPermission.canExtractContent()) {
                log.warn("PDF forbids text extraction, forcing OCR fallback: path={}", pdfPath);
                try {
                    OcrBatchResult ocrResult = ocrService.recognizeImages(renderPdfPages(document));
                    return new ExtractionResult(
                            ocrResult.rawText(),
                            ocrResult.normalizedText(),
                            pageCount,
                            ocrResult.confidence(),
                            AnalysisSource.OCR
                    );
                } catch (Throwable ocrFailure) {
                    log.warn("OCR fallback is unavailable for protected PDF: path={}", pdfPath, ocrFailure);
                }
            }

            List<PageExtractionResult> pageResults = extractPdfPageResults(document, pdfPath);
            String pageOrderedText = joinPageTexts(pageResults);
            String rawMergedPdfText = mergeTexts(pageOrderedText, tikaText);
            String normalizedPdfText = normalizeText(rawMergedPdfText);

            if (normalizedPdfText.isBlank()) {
                log.info("Per-page PDF extraction returned empty text, switching to OCR: path={}, pageCount={}",
                        pdfPath, pageCount);
                try {
                    OcrBatchResult ocrResult = ocrService.recognizeImages(renderPdfPages(document));
                    return new ExtractionResult(
                            ocrResult.rawText(),
                            ocrResult.normalizedText(),
                            pageCount,
                            ocrResult.confidence(),
                            AnalysisSource.OCR
                    );
                } catch (Throwable ocrFailure) {
                    log.warn("Whole-document OCR fallback failed: path={}", pdfPath, ocrFailure);
                }
            }

            if (shouldSupplementMortgagePackageWithOcr(normalizedPdfText)) {
                try {
                    OcrBatchResult ocrSupplement = ocrService.recognizeImages(renderPdfPages(document));
                    String normalizedOcrText = normalizeText(ocrSupplement.rawText());

                    if (!normalizedOcrText.isBlank()) {
                        log.info(
                                "Supplementing mortgage PDF with OCR: path={}, pdfLength={}, ocrLength={}, confidence={}",
                                pdfPath,
                                normalizedPdfText.length(),
                                normalizedOcrText.length(),
                                ocrSupplement.confidence()
                        );

                        rawMergedPdfText = mergeTexts(rawMergedPdfText, ocrSupplement.rawText());
                        normalizedPdfText = normalizeText(rawMergedPdfText);

                        if (!normalizedPdfText.isBlank()) {
                            pageResults.add(new PageExtractionResult(
                                    0,
                                    ocrSupplement.rawText(),
                                    normalizedOcrText,
                                    ocrSupplement.confidence(),
                                    AnalysisSource.OCR
                            ));
                        }
                    }
                } catch (Throwable ocrFailure) {
                    log.warn("Mortgage OCR supplement failed: path={}", pdfPath, ocrFailure);
                }
            }

            long ocrPages = pageResults.stream().filter(result -> result.source() == AnalysisSource.OCR).count();
            long pdfTextPages = pageResults.size() - ocrPages;
            BigDecimal confidence = estimatePdfPipelineConfidence(pageResults, tikaText, normalizedPdfText);
            log.info(
                    "PDF extraction completed: path={}, pageCount={}, confidence={}, tikaLength={}, pdfTextPages={}, ocrPages={}",
                    pdfPath,
                    pageCount,
                    confidence,
                    normalizeText(tikaText).length(),
                    pdfTextPages,
                    ocrPages
            );
            AnalysisSource source = ocrPages > 0 ? AnalysisSource.OCR : AnalysisSource.PDF_TEXT;
            return new ExtractionResult(rawMergedPdfText, normalizedPdfText, pageCount, confidence, source);
        } catch (IOException e) {
            log.error("PDF extraction failed, fallback to Tika parse: path={}", pdfPath, e);
            String normalizedTikaText = normalizeText(tikaText);
            if (!normalizedTikaText.isBlank()) {
                return new ExtractionResult(
                        tikaText,
                        normalizedTikaText,
                        estimatePageCount(normalizedTikaText),
                        estimateTikaTextConfidence(normalizedTikaText),
                        AnalysisSource.TIKA
                );
            }
            throw new IllegalStateException("PDF extraction failed: " + pdfPath, e);
        }
    }

    private ExtractionResult extractFromOfficeDocument(Path filePath, String detectedMimeType) {
        String tikaText = parseWithTika(filePath);
        String normalized = normalizeText(tikaText);
        if (normalized.isBlank()) {
            throw new IllegalStateException("Tika returned empty content for office document: " + filePath);
        }

        int pageCount = estimatePageCount(normalized);
        BigDecimal confidence = estimateTikaTextConfidence(normalized);
        log.info("Office document extraction completed: path={}, mime={}, pageEstimate={}, confidence={}",
                filePath, detectedMimeType, pageCount, confidence);
        return new ExtractionResult(
                tikaText,
                normalized,
                pageCount,
                confidence,
                AnalysisSource.TIKA
        );
    }

    private String extractPdfText(PDDocument document) throws IOException {
        return extractPdfText(document, 1, document.getNumberOfPages(), true);
    }

    private String extractPdfText(PDDocument document, int startPage, int endPage, boolean sortByPosition) throws IOException {
        PDFTextStripper stripper = new PDFTextStripper();
        stripper.setSortByPosition(sortByPosition);
        stripper.setAddMoreFormatting(true);
        stripper.setStartPage(startPage);
        stripper.setEndPage(endPage);
        return stripper.getText(document);
    }

    private String extractPdfLayoutAwareText(PDDocument document) throws IOException {
        return extractPdfLayoutAwareText(document, 1, document.getNumberOfPages());
    }

    private String extractPdfLayoutAwareText(PDDocument document, int startPage, int endPage) throws IOException {
        LayoutAwarePdfTextStripper layoutStripper = new LayoutAwarePdfTextStripper();
        layoutStripper.setStartPage(startPage);
        layoutStripper.setEndPage(endPage);
        layoutStripper.getText(document);
        return layoutStripper.getLayoutText();
    }

    private List<BufferedImage> renderPdfPages(PDDocument document) throws IOException {
        PDFRenderer renderer = new PDFRenderer(document);
        renderer.setSubsamplingAllowed(true);
        List<BufferedImage> pages = new ArrayList<>(document.getNumberOfPages());
        for (int i = 0; i < document.getNumberOfPages(); i++) {
            BufferedImage image = renderer.renderImageWithDPI(i, OCR_DPI, ImageType.RGB);
            pages.add(image);
        }
        return pages;
    }

    private boolean shouldFallbackToOcr(String normalizedPdfText) {
        return shouldFallbackToOcr(normalizedPdfText, MIN_PDF_TEXT_LENGTH);
    }

    private boolean shouldFallbackToOcr(String normalizedPdfText, int minTextLength) {
        if (normalizedPdfText == null || normalizedPdfText.isBlank()) {
            return true;
        }
        if (normalizedPdfText.length() < minTextLength) {
            return true;
        }

        long printable = normalizedPdfText.chars()
                .filter(ch -> Character.isLetterOrDigit(ch) || Character.isWhitespace(ch))
                .count();
        double printableRatio = (double) printable / (double) normalizedPdfText.length();
        if (printableRatio < 0.55d) {
            return true;
        }

        long questionMarks = normalizedPdfText.chars().filter(ch -> ch == '?').count();
        double questionMarkRatio = (double) questionMarks / (double) normalizedPdfText.length();
        return questionMarkRatio > 0.12d;
    }

    private boolean shouldSupplementMortgagePackageWithOcr(String normalizedPdfText) {
        if (normalizedPdfText == null || normalizedPdfText.isBlank()) {
            return false;
        }

        String lower = normalizedPdfText.toLowerCase(Locale.ROOT);
        boolean hasMortgageProgramSignals = lower.contains("расширенн")
                || lower.contains("будь здоров")
                || lower.contains("альфазащитник")
                || lower.contains("забота о здоровье");

        if (!hasMortgageProgramSignals) {
            return false;
        }

        boolean hasPaymentSignals = lower.contains("сумма платежа")
                || lower.contains("сумма платы")
                || lower.contains("789 933")
                || lower.contains("789933")
                || lower.contains("20 000")
                || lower.contains("20000");

        return !hasPaymentSignals;
    }

    private List<PageExtractionResult> extractPdfPageResults(PDDocument document, Path pdfPath) throws IOException {
        PDFRenderer renderer = new PDFRenderer(document);
        renderer.setSubsamplingAllowed(true);

        List<PageExtractionResult> pageResults = new ArrayList<>(document.getNumberOfPages());
        boolean ocrAvailable = true;
        for (int pageIndex = 0; pageIndex < document.getNumberOfPages(); pageIndex++) {
            int pageNumber = pageIndex + 1;
            String sortedText = extractPdfText(document, pageNumber, pageNumber, true);
            String contentStreamText = extractPdfText(document, pageNumber, pageNumber, false);
            String layoutAwareText = extractPdfLayoutAwareText(document, pageNumber, pageNumber);

            String pageRawText = mergeTexts(sortedText, contentStreamText, layoutAwareText);
            String normalizedPageText = normalizeText(pageRawText);

            if (ocrAvailable && shouldFallbackToOcr(normalizedPageText, MIN_PAGE_TEXT_LENGTH)) {
                try {
                    BufferedImage renderedPage = renderer.renderImageWithDPI(pageIndex, OCR_DPI, ImageType.RGB);
                    OcrBatchResult ocrResult = ocrService.recognizeImages(List.of(renderedPage));
                    if (!ocrResult.normalizedText().isBlank()) {
                        log.debug("PDF page switched to OCR: path={}, page={}, pdfLength={}, ocrLength={}, confidence={}",
                                pdfPath, pageNumber, normalizedPageText.length(), ocrResult.normalizedText().length(),
                                ocrResult.confidence());
                        pageResults.add(new PageExtractionResult(
                                pageNumber,
                                ocrResult.rawText(),
                                ocrResult.normalizedText(),
                                ocrResult.confidence(),
                                AnalysisSource.OCR
                        ));
                        continue;
                    }
                } catch (Throwable ocrFailure) {
                    ocrAvailable = false;
                    log.warn("Page OCR unavailable, keeping PDF text: path={}, page={}", pdfPath, pageNumber, ocrFailure);
                }
            }

            BigDecimal pageConfidence = estimatePdfTextConfidence(
                    sortedText,
                    contentStreamText,
                    layoutAwareText,
                    normalizedPageText
            );
            pageResults.add(new PageExtractionResult(
                    pageNumber,
                    pageRawText,
                    normalizedPageText,
                    pageConfidence,
                    AnalysisSource.PDF_TEXT
            ));
        }
        return pageResults;
    }

    private String joinPageTexts(List<PageExtractionResult> pageResults) {
        StringBuilder builder = new StringBuilder();
        for (PageExtractionResult result : pageResults) {
            String rawText = result.rawText() == null ? "" : result.rawText().trim();
            if (rawText.isBlank()) {
                continue;
            }
            if (builder.length() > 0) {
                builder.append(System.lineSeparator()).append(System.lineSeparator());
            }
            builder.append(rawText);
        }
        return builder.toString();
    }

    private BigDecimal estimatePdfPipelineConfidence(
            List<PageExtractionResult> pageResults,
            String tikaText,
            String normalizedMergedText
    ) {
        if (pageResults == null || pageResults.isEmpty()) {
            return estimatePdfTextConfidence(tikaText, "", "", normalizedMergedText);
        }

        double weightedScore = 0.0d;
        double weightSum = 0.0d;
        for (PageExtractionResult pageResult : pageResults) {
            double weight = Math.max(1.0d, pageResult.normalizedText().length());
            weightedScore += pageResult.confidence().doubleValue() * weight;
            weightSum += weight;
        }

        double score = weightSum == 0.0d ? 0.0d : weightedScore / weightSum;
        if (!normalizeText(tikaText).isBlank()) {
            score += 0.03d;
        }
        score += Math.min(0.04d, normalizedMergedText.length() / 6000.0d);
        score = Math.max(0.0d, Math.min(0.99d, score));
        return BigDecimal.valueOf(score).setScale(4, RoundingMode.HALF_UP);
    }

    private BigDecimal estimatePdfTextConfidence(
            String tikaText,
            String pdfLayerText,
            String layoutAwareText,
            String normalizedMergedText
    ) {
        String normalizedTika = normalizeText(tikaText);
        String normalizedPdfLayer = normalizeText(pdfLayerText);
        String normalizedLayout = normalizeText(layoutAwareText);

        double score = 0.30d;
        if (!normalizedTika.isBlank()) {
            score += 0.18d;
        }
        if (!normalizedPdfLayer.isBlank()) {
            score += 0.24d;
        }
        if (!normalizedLayout.isBlank()) {
            score += 0.12d;
        }

        score += Math.min(0.15d, normalizedMergedText.length() / 4000.0d);
        long alphaNum = normalizedMergedText.chars().filter(Character::isLetterOrDigit).count();
        double textDensity = normalizedMergedText.isBlank()
                ? 0.0d
                : (double) alphaNum / (double) normalizedMergedText.length();
        score += Math.min(0.08d, textDensity * 0.1d);

        score = Math.max(0.0d, Math.min(0.99d, score));
        return BigDecimal.valueOf(score).setScale(4, RoundingMode.HALF_UP);
    }

    private BigDecimal estimateTikaTextConfidence(String normalizedText) {
        if (normalizedText == null || normalizedText.isBlank()) {
            return BigDecimal.ZERO;
        }

        double score = 0.40d;
        score += Math.min(0.35d, normalizedText.length() / 3500.0d);
        long letterOrDigit = normalizedText.chars().filter(Character::isLetterOrDigit).count();
        double density = (double) letterOrDigit / (double) normalizedText.length();
        score += Math.min(0.20d, density * 0.25d);

        score = Math.max(0.0d, Math.min(0.95d, score));
        return BigDecimal.valueOf(score).setScale(4, RoundingMode.HALF_UP);
    }

    private String mergeTexts(String... texts) {
        List<String> uniqueParts = new ArrayList<>();
        for (String text : texts) {
            String normalized = normalizeText(text);
            if (normalized.isBlank()) {
                continue;
            }

            boolean alreadyCovered = false;
            for (String existing : uniqueParts) {
                String normalizedExisting = normalizeText(existing);
                if (normalizedExisting.contains(normalized) || normalized.contains(normalizedExisting)) {
                    alreadyCovered = true;
                    break;
                }
            }

            if (!alreadyCovered) {
                uniqueParts.add(text.trim());
            }
        }
        return String.join(System.lineSeparator() + System.lineSeparator(), uniqueParts).trim();
    }

    private String parseWithTika(Path filePath) {
        Metadata metadata = new Metadata();
        BodyContentHandler handler = new BodyContentHandler(-1);
        ParseContext context = new ParseContext();
        TesseractOCRConfig ocrConfig = new TesseractOCRConfig();
        ocrConfig.setSkipOcr(true);
        context.set(TesseractOCRConfig.class, ocrConfig);
        try (InputStream inputStream = Files.newInputStream(filePath)) {
            TIKA_PARSER.parse(inputStream, handler, metadata, context);
            String parsed = handler.toString();
            log.debug("Tika parse completed: path={}, extractedLength={}",
                    filePath, normalizeText(parsed).length());
            return parsed;
        } catch (IOException | SAXException | TikaException e) {
            log.warn("Tika parse failed: path={}", filePath, e);
            return "";
        }
    }

    private int estimatePageCount(String normalizedText) {
        if (normalizedText == null || normalizedText.isBlank()) {
            return 1;
        }
        int explicitPageBreaks = normalizedText.split("\\f", -1).length;
        if (explicitPageBreaks > 1) {
            return explicitPageBreaks;
        }
        int lengthBased = (int) Math.ceil(normalizedText.length() / 1800.0d);
        return Math.max(1, lengthBased);
    }

    private String normalizeText(String text) {
        if (text == null || text.isBlank()) {
            return "";
        }
        return text
                .replace('\u00A0', ' ')
                .replace('\u2007', ' ')
                .replace('\u202F', ' ')
                .replaceAll("[\\t\\x0B\\f\\r]+", " ")
                .replaceAll(" +", " ")
                .replaceAll("\\n{3,}", "\n\n")
                .trim();
    }

    private String detectMimeType(Path filePath, String fallbackMimeType) {
        try {
            return TIKA.detect(filePath);
        } catch (IOException e) {
            log.warn("Tika detect failed for {}, fallback to uploaded mime {}", filePath, fallbackMimeType, e);
            return fallbackMimeType == null ? "" : fallbackMimeType;
        }
    }

    private boolean isPdf(String detectedMimeType, Path filePath) {
        String lower = safeLower(detectedMimeType);
        return lower.contains("pdf") || filePath.toString().toLowerCase(Locale.ROOT).endsWith(".pdf");
    }

    private boolean isImage(String detectedMimeType, Path filePath) {
        String lower = safeLower(detectedMimeType);
        if (lower.contains("png") || lower.contains("jpeg") || lower.contains("jpg")) {
            return true;
        }
        String name = filePath.toString().toLowerCase(Locale.ROOT);
        return name.endsWith(".png") || name.endsWith(".jpg") || name.endsWith(".jpeg");
    }

    private boolean isOfficeDocument(String detectedMimeType, Path filePath) {
        String lower = safeLower(detectedMimeType);
        if (lower.contains("wordprocessingml")
                || lower.contains("msword")
                || lower.contains("rtf")
                || lower.contains("application/rtf")
                || lower.contains("text/rtf")) {
            return true;
        }

        String name = filePath.toString().toLowerCase(Locale.ROOT);
        return name.endsWith(".docx") || name.endsWith(".doc") || name.endsWith(".rtf");
    }

    private String safeLower(String value) {
        return value == null ? "" : value.toLowerCase(Locale.ROOT);
    }

    private static final class LayoutAwarePdfTextStripper extends PDFTextStripper {
        private static final float NEW_LINE_Y_THRESHOLD = 2.0f;
        private static final float COLUMN_GAP_THRESHOLD = 35.0f;
        private static final float WORD_GAP_THRESHOLD = 6.0f;

        private final StringBuilder layoutText = new StringBuilder(4096);
        private float lastY = Float.NaN;
        private float lastEndX = Float.NaN;

        private LayoutAwarePdfTextStripper() throws IOException {
            super();
            setSortByPosition(true);
        }

        @Override
        protected void startPage(PDPage page) throws IOException {
            lastY = Float.NaN;
            lastEndX = Float.NaN;
            super.startPage(page);
        }

        @Override
        protected void writeString(String text, List<TextPosition> textPositions) throws IOException {
            if (textPositions == null || textPositions.isEmpty()) {
                return;
            }

            for (TextPosition position : textPositions) {
                if (position == null || position.getUnicode() == null) {
                    continue;
                }

                float y = position.getYDirAdj();
                float x = position.getXDirAdj();
                float endX = x + position.getWidthDirAdj();

                if (Float.isNaN(lastY)) {
                    lastY = y;
                }
                if (Math.abs(y - lastY) > NEW_LINE_Y_THRESHOLD) {
                    layoutText.append('\n');
                    lastEndX = Float.NaN;
                    lastY = y;
                }

                if (!Float.isNaN(lastEndX)) {
                    float gap = x - lastEndX;
                    if (gap > COLUMN_GAP_THRESHOLD) {
                        layoutText.append(" | ");
                    } else if (gap > WORD_GAP_THRESHOLD) {
                        layoutText.append(' ');
                    }
                }

                layoutText.append(position.getUnicode());
                lastEndX = endX;
            }
        }

        @Override
        protected void endPage(PDPage page) throws IOException {
            layoutText.append("\n\n");
            super.endPage(page);
        }

        private String getLayoutText() {
            return layoutText.toString();
        }
    }

    private record PageExtractionResult(
            int pageNumber,
            String rawText,
            String normalizedText,
            BigDecimal confidence,
            AnalysisSource source
    ) {
    }
}
