package com.helpzaim.refund.tools;

import com.fasterxml.jackson.databind.ObjectMapper;
import com.fasterxml.jackson.databind.SerializationFeature;
import com.helpzaim.refund.servicedetection.model.ServiceDetectionResult;
import com.helpzaim.refund.servicedetection.service.impl.ServiceDetectionEngineImpl;
import com.helpzaim.refund.servicedetection.service.impl.ServicePatternRepositoryImpl;
import org.apache.pdfbox.Loader;
import org.apache.pdfbox.pdmodel.PDDocument;
import org.apache.pdfbox.text.PDFTextStripper;
import org.apache.tika.exception.TikaException;
import org.apache.tika.metadata.Metadata;
import org.apache.tika.parser.AutoDetectParser;
import org.apache.tika.parser.ParseContext;
import org.apache.tika.parser.ocr.TesseractOCRConfig;
import org.apache.tika.sax.BodyContentHandler;
import org.xml.sax.SAXException;

import java.io.IOException;
import java.io.InputStream;
import java.nio.file.Files;
import java.nio.file.Path;
import java.util.Locale;

public final class ServiceDetectionPreviewRunner {

    private static final AutoDetectParser TIKA_PARSER = new AutoDetectParser();
    private static final ObjectMapper OBJECT_MAPPER = new ObjectMapper().enable(SerializationFeature.INDENT_OUTPUT);

    private ServiceDetectionPreviewRunner() {
    }

    public static void main(String[] args) throws Exception {
        if (args.length == 0) {
            throw new IllegalArgumentException("Usage: ServiceDetectionPreviewRunner <file-path>");
        }

        Path filePath = Path.of(args[0]).toAbsolutePath().normalize();
        if (!Files.exists(filePath) || !Files.isRegularFile(filePath)) {
            throw new IllegalArgumentException("File does not exist: " + filePath);
        }

        String mergedText = extractText(filePath);
        ServicePatternRepositoryImpl patternRepository = new ServicePatternRepositoryImpl(OBJECT_MAPPER);
        ServiceDetectionEngineImpl engine = new ServiceDetectionEngineImpl(patternRepository);
        ServiceDetectionResult result = engine.detect(mergedText);

        System.out.println(OBJECT_MAPPER.writeValueAsString(result));
    }

    private static String extractText(Path filePath) {
        String tikaText = parseWithTika(filePath);
        if (filePath.toString().toLowerCase(Locale.ROOT).endsWith(".pdf")) {
            String pdfText = parseWithPdfBox(filePath);
            if (!pdfText.isBlank()) {
                return tikaText + System.lineSeparator() + System.lineSeparator() + pdfText;
            }
        }
        return tikaText;
    }

    private static String parseWithTika(Path filePath) {
        Metadata metadata = new Metadata();
        BodyContentHandler handler = new BodyContentHandler(-1);
        ParseContext context = new ParseContext();
        TesseractOCRConfig ocrConfig = new TesseractOCRConfig();
        ocrConfig.setSkipOcr(true);
        context.set(TesseractOCRConfig.class, ocrConfig);

        try (InputStream inputStream = Files.newInputStream(filePath)) {
            TIKA_PARSER.parse(inputStream, handler, metadata, context);
            return handler.toString();
        } catch (IOException | SAXException | TikaException e) {
            return "";
        }
    }

    private static String parseWithPdfBox(Path filePath) {
        try (PDDocument document = Loader.loadPDF(filePath.toFile())) {
            PDFTextStripper stripper = new PDFTextStripper();
            stripper.setSortByPosition(true);
            stripper.setAddMoreFormatting(true);
            stripper.setStartPage(1);
            stripper.setEndPage(document.getNumberOfPages());
            return stripper.getText(document);
        } catch (IOException e) {
            return "";
        }
    }
}
