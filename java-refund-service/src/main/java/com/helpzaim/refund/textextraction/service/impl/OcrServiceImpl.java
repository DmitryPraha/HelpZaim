package com.helpzaim.refund.textextraction.service.impl;

import com.recognition.software.jdeskew.ImageDeskew;
import com.helpzaim.refund.textextraction.model.ExtractionFragment;
import com.helpzaim.refund.textextraction.model.OcrBatchResult;
import com.helpzaim.refund.textextraction.service.OcrService;
import net.sourceforge.tess4j.ITessAPI;
import net.sourceforge.tess4j.Tesseract;
import net.sourceforge.tess4j.TesseractException;
import net.sourceforge.tess4j.Word;
import net.sourceforge.tess4j.util.ImageHelper;
import org.slf4j.Logger;
import org.slf4j.LoggerFactory;
import org.springframework.stereotype.Service;

import javax.imageio.ImageIO;
import java.awt.Rectangle;
import java.awt.image.BufferedImage;
import java.io.File;
import java.io.IOException;
import java.math.BigDecimal;
import java.math.RoundingMode;
import java.nio.file.Files;
import java.nio.file.Path;
import java.util.ArrayList;
import java.util.Arrays;
import java.util.List;
import java.util.Locale;
import java.util.concurrent.atomic.AtomicBoolean;

@Service
public class OcrServiceImpl implements OcrService {

    private static final Logger log = LoggerFactory.getLogger(OcrServiceImpl.class);

    private static final int OCR_DPI = 300;
    private static final String OCR_LANGUAGE = "rus+eng";
    private static final int OCR_PSM = 1; // Auto page segmentation with OSD.
    private static final int OCR_OEM = ITessAPI.TessOcrEngineMode.OEM_LSTM_ONLY;
    private static final int MIN_OCR_TARGET_WIDTH = 1800;
    private static final double MINIMUM_DESKEW_THRESHOLD = 0.05d;
    private static final String OCR_ENABLED_ENV = "HELPZAIM_OCR_ENABLED";
    private static final AtomicBoolean OCR_RUNTIME_AVAILABLE = new AtomicBoolean(true);
    private static final List<Path> DEFAULT_NATIVE_LIBRARY_PATHS = List.of(
            Path.of("/opt/homebrew/lib"),
            Path.of("/usr/local/lib"),
            Path.of("/usr/lib")
    );
    private static final List<Path> DEFAULT_TESSDATA_PATHS = List.of(
            Path.of("/opt/homebrew/share/tessdata"),
            Path.of("/usr/local/share/tessdata"),
            Path.of("/usr/share/tessdata")
    );

    @Override
    public OcrBatchResult recognizeImageFile(Path filePath) {
        if (filePath == null || !Files.exists(filePath)) {
            throw new IllegalArgumentException("Image path is invalid: " + filePath);
        }

        try {
            BufferedImage image = ImageIO.read(filePath.toFile());
            if (image == null) {
                throw new IllegalArgumentException("Unsupported or broken image file: " + filePath);
            }
            return recognizeImages(List.of(image));
        } catch (IOException e) {
            throw new IllegalStateException("Failed to read image: " + filePath, e);
        }
    }

    @Override
    public OcrBatchResult recognizeImages(List<BufferedImage> images) {
        if (images == null || images.isEmpty()) {
            return new OcrBatchResult("", "", 0, BigDecimal.ZERO);
        }

        Tesseract tesseract = buildTesseract();
        StringBuilder rawTextBuilder = new StringBuilder();
        List<Float> wordConfidences = new ArrayList<>();
        List<ExtractionFragment> fragments = new ArrayList<>();

        int pageNo = 0;
        for (BufferedImage image : images) {
            pageNo++;
            if (image == null) {
                log.warn("Skipping null image at page {}", pageNo);
                continue;
            }

            try {
                BufferedImage preparedImage = preprocessImage(image);
                String pageText = tesseract.doOCR(preparedImage);
                rawTextBuilder.append(pageText).append(System.lineSeparator());

                List<Word> words = tesseract.getWords(preparedImage, ITessAPI.TessPageIteratorLevel.RIL_WORD);
                for (Word word : words) {
                    if (word != null && word.getText() != null && !word.getText().isBlank()) {
                        float conf = word.getConfidence();
                        if (conf > 0) {
                            wordConfidences.add(conf);
                        }
                    }
                }
                fragments.addAll(extractLineFragments(words, pageNo));

                log.debug("OCR page {} processed: original={}x{}, prepared={}x{}, textLength={}, words={}",
                        pageNo,
                        image.getWidth(),
                        image.getHeight(),
                        preparedImage.getWidth(),
                        preparedImage.getHeight(),
                        pageText.length(),
                        words.size());
            } catch (TesseractException e) {
                log.error("OCR failed on page {}", pageNo, e);
            } catch (NoClassDefFoundError | ExceptionInInitializerError | UnsatisfiedLinkError fatal) {
                OCR_RUNTIME_AVAILABLE.set(false);
                throw new IllegalStateException("Native OCR runtime became unavailable during recognition", fatal);
            }
        }

        String rawText = rawTextBuilder.toString().trim();
        String normalizedText = normalizeText(rawText);
        BigDecimal confidence = calculateConfidence(wordConfidences);
        int pageCount = images.size();

        log.info("OCR completed: pages={}, rawTextLength={}, confidence={}", pageCount, rawText.length(), confidence);
        return new OcrBatchResult(rawText, normalizedText, pageCount, confidence, List.copyOf(fragments));
    }

    private Tesseract buildTesseract() {
        if (!isOcrEnabled()) {
            throw new IllegalStateException("OCR disabled by environment: HELPZAIM_OCR_ENABLED=false");
        }
        if (!OCR_RUNTIME_AVAILABLE.get()) {
            throw new IllegalStateException("OCR runtime is unavailable in the current process");
        }
        configureNativeLibraryPath();
        Path tessdataPath = resolveTessdataPath()
                .orElseThrow(() -> new IllegalStateException(
                        "Tesseract tessdata path with rus/eng models is not found. " +
                                "Set TESSDATA_PREFIX or install tessdata (rus, eng)."
                ));

        try {
            Tesseract tesseract = new Tesseract();
            tesseract.setDatapath(tessdataPath.toString());
            tesseract.setLanguage(OCR_LANGUAGE);
            tesseract.setOcrEngineMode(OCR_OEM);
            tesseract.setPageSegMode(OCR_PSM);
            tesseract.setVariable("user_defined_dpi", String.valueOf(OCR_DPI));
            tesseract.setVariable("preserve_interword_spaces", "1");
            log.debug("Tesseract initialized: datapath={}, language={}", tessdataPath, OCR_LANGUAGE);
            return tesseract;
        } catch (UnsatisfiedLinkError error) {
            OCR_RUNTIME_AVAILABLE.set(false);
            throw new IllegalStateException(
                    "Native Tesseract library is not available. Install libtesseract and expose it to the runtime.",
                    error
            );
        } catch (NoClassDefFoundError error) {
            OCR_RUNTIME_AVAILABLE.set(false);
            throw new IllegalStateException(
                    "Tess4J runtime initialization failed. Native OCR will be disabled for this process.",
                    error
            );
        }
    }

    private void configureNativeLibraryPath() {
        String current = System.getProperty("jna.library.path");
        if (current != null && !current.isBlank()) {
            return;
        }

        String envPath = System.getenv("JNA_LIBRARY_PATH");
        if (envPath != null && !envPath.isBlank()) {
            System.setProperty("jna.library.path", envPath.trim());
            log.debug("Configured jna.library.path from environment={}", envPath.trim());
            return;
        }

        List<String> existingPaths = DEFAULT_NATIVE_LIBRARY_PATHS.stream()
                .filter(Files::isDirectory)
                .map(path -> path.toAbsolutePath().normalize().toString())
                .toList();
        if (existingPaths.isEmpty()) {
            return;
        }

        String joined = String.join(File.pathSeparator, existingPaths);
        System.setProperty("jna.library.path", joined);
        log.debug("Configured jna.library.path={}", joined);
    }

    private BufferedImage preprocessImage(BufferedImage sourceImage) {
        BufferedImage image = ImageHelper.removeAlphaChannel(sourceImage);
        image = ImageHelper.convertImageToGrayscale(image);
        image = deskewImage(image);

        if (image.getWidth() < MIN_OCR_TARGET_WIDTH) {
            double scale = (double) MIN_OCR_TARGET_WIDTH / (double) image.getWidth();
            int targetWidth = Math.max(MIN_OCR_TARGET_WIDTH, (int) Math.round(image.getWidth() * scale));
            int targetHeight = Math.max(1, (int) Math.round(image.getHeight() * scale));
            image = ImageHelper.getScaledInstance(image, targetWidth, targetHeight);
        }

        return image;
    }

    private BufferedImage deskewImage(BufferedImage image) {
        ImageDeskew imageDeskew = new ImageDeskew(image);
        double skewAngle = imageDeskew.getSkewAngle();
        if (Math.abs(skewAngle) <= MINIMUM_DESKEW_THRESHOLD) {
            return image;
        }

        log.debug("Deskewing OCR image: skewAngle={}", skewAngle);
        return ImageHelper.rotateImage(image, -skewAngle);
    }

    private boolean isOcrEnabled() {
        String enabled = System.getenv(OCR_ENABLED_ENV);
        if (enabled == null) {
            return true;
        }
        return !"false".equals(enabled.trim().toLowerCase(Locale.ROOT));
    }

    private java.util.Optional<Path> resolveTessdataPath() {
        String envPath = System.getenv("TESSDATA_PREFIX");
        if (envPath != null && !envPath.isBlank()) {
            Path candidate = Path.of(envPath);
            if (isValidTessdata(candidate)) {
                return java.util.Optional.of(candidate);
            }
        }
        for (Path path : DEFAULT_TESSDATA_PATHS) {
            if (isValidTessdata(path)) {
                return java.util.Optional.of(path);
            }
        }
        return java.util.Optional.empty();
    }

    private boolean isValidTessdata(Path path) {
        if (path == null || !Files.isDirectory(path)) {
            return false;
        }
        return Arrays.stream(OCR_LANGUAGE.split("\\+"))
                .map(lang -> path.resolve(lang + ".traineddata"))
                .allMatch(Files::exists);
    }

    private BigDecimal calculateConfidence(List<Float> wordConfidences) {
        if (wordConfidences.isEmpty()) {
            return BigDecimal.ZERO;
        }
        double averagePercent = wordConfidences.stream()
                .mapToDouble(Float::doubleValue)
                .average()
                .orElse(0.0);
        double normalized = Math.max(0.0, Math.min(1.0, averagePercent / 100.0));
        return BigDecimal.valueOf(normalized).setScale(4, RoundingMode.HALF_UP);
    }

    private List<ExtractionFragment> extractLineFragments(List<Word> words, int pageNo) {
        if (words == null || words.isEmpty()) {
            return List.of();
        }

        List<Word> cleanedWords = words.stream()
                .filter(word -> word != null && word.getText() != null && !word.getText().isBlank() && word.getBoundingBox() != null)
                .sorted((left, right) -> {
                    Rectangle a = left.getBoundingBox();
                    Rectangle b = right.getBoundingBox();
                    int byY = Integer.compare(a.y, b.y);
                    if (byY != 0) {
                        return byY;
                    }
                    return Integer.compare(a.x, b.x);
                })
                .toList();

        if (cleanedWords.isEmpty()) {
            return List.of();
        }

        List<ExtractionFragment> lineFragments = new ArrayList<>();
        List<Word> currentLine = new ArrayList<>();
        int lineIndex = 0;

        for (Word word : cleanedWords) {
            if (currentLine.isEmpty()) {
                currentLine.add(word);
                continue;
            }

            Rectangle firstBounds = currentLine.get(0).getBoundingBox();
            Rectangle currentBounds = word.getBoundingBox();
            int avgHeight = Math.max(1, currentLine.stream()
                    .map(Word::getBoundingBox)
                    .mapToInt(box -> box.height)
                    .sum() / currentLine.size());
            int threshold = Math.max(12, (int) Math.round(avgHeight * 0.65d));

            if (Math.abs(currentBounds.y - firstBounds.y) <= threshold) {
                currentLine.add(word);
                continue;
            }

            lineIndex++;
            lineFragments.add(toLineFragment(pageNo, lineIndex, currentLine));
            currentLine = new ArrayList<>();
            currentLine.add(word);
        }

        if (!currentLine.isEmpty()) {
            lineIndex++;
            lineFragments.add(toLineFragment(pageNo, lineIndex, currentLine));
        }

        return lineFragments;
    }

    private ExtractionFragment toLineFragment(int pageNo, int lineIndex, List<Word> words) {
        Rectangle bounds = null;
        StringBuilder text = new StringBuilder();
        double confidenceSum = 0.0d;
        int confidenceCount = 0;

        for (Word word : words) {
            bounds = union(bounds, word.getBoundingBox());
            if (text.length() > 0) {
                text.append(' ');
            }
            text.append(word.getText().trim());

            if (word.getConfidence() > 0) {
                confidenceSum += word.getConfidence() / 100.0d;
                confidenceCount++;
            }
        }

        BigDecimal confidence = confidenceCount == 0
                ? null
                : BigDecimal.valueOf(confidenceSum / confidenceCount).setScale(4, RoundingMode.HALF_UP);

        return new ExtractionFragment(
                pageNo,
                lineIndex,
                text.toString().trim(),
                toCoordinate(bounds == null ? 0 : bounds.x),
                toCoordinate(bounds == null ? 0 : bounds.y),
                toCoordinate(bounds == null ? 0 : bounds.width),
                toCoordinate(bounds == null ? 0 : bounds.height),
                confidence
        );
    }

    private Rectangle union(Rectangle current, Rectangle next) {
        if (current == null) {
            return new Rectangle(next);
        }
        return current.union(next);
    }

    private BigDecimal toCoordinate(int value) {
        return BigDecimal.valueOf(value).setScale(2, RoundingMode.HALF_UP);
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
}
