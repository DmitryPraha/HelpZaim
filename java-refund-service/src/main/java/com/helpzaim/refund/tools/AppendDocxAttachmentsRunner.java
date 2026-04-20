package com.helpzaim.refund.tools;

import org.apache.pdfbox.Loader;
import org.apache.pdfbox.pdmodel.PDDocument;
import org.apache.pdfbox.rendering.ImageType;
import org.apache.pdfbox.rendering.PDFRenderer;
import org.docx4j.dml.wordprocessingDrawing.Inline;
import org.docx4j.openpackaging.packages.WordprocessingMLPackage;
import org.docx4j.openpackaging.parts.WordprocessingML.BinaryPartAbstractImage;
import org.docx4j.openpackaging.parts.WordprocessingML.MainDocumentPart;
import org.docx4j.wml.Br;
import org.docx4j.wml.Drawing;
import org.docx4j.wml.HpsMeasure;
import org.docx4j.wml.ObjectFactory;
import org.docx4j.wml.P;
import org.docx4j.wml.R;
import org.docx4j.wml.RFonts;
import org.docx4j.wml.RPr;
import org.docx4j.wml.STBrType;
import org.docx4j.wml.Text;

import javax.imageio.ImageIO;
import java.io.ByteArrayInputStream;
import java.awt.image.BufferedImage;
import java.io.ByteArrayOutputStream;
import java.nio.file.Files;
import java.nio.file.Path;
import java.util.Locale;

public final class AppendDocxAttachmentsRunner {

    private static final ObjectFactory WML = new ObjectFactory();
    private static final float PDF_DPI = 96.0f;
    private static final double DEFAULT_IMAGE_DPI = 96.0d;
    private static final long EMU_PER_TWIP = 635L;
    // Printable content box on A4 with margins, leaving room for the title line.
    private static final int ATTACHMENT_IMAGE_MAX_WIDTH_TWIPS = 9300;
    private static final int ATTACHMENT_IMAGE_MAX_HEIGHT_TWIPS = 11800;
    private static final int DOC_FONT_HALF_POINTS = 24;
    private static long nextDocPrId = 7000L;
    private static int nextCNvPrId = 7000;

    private AppendDocxAttachmentsRunner() {
    }

    public static void main(String[] args) throws Exception {
        if (args.length < 1) {
            System.err.println("Usage: AppendDocxAttachmentsRunner <docx-path> [passport-path|-] [contract-path|-]");
            System.exit(1);
            return;
        }

        Path docxPath = Path.of(args[0]).toAbsolutePath().normalize();
        Path passportPath = args.length > 1 ? parseOptionalPath(args[1]) : null;
        Path contractPath = args.length > 2 ? parseOptionalPath(args[2]) : null;

        if (!Files.exists(docxPath)) {
            throw new IllegalStateException("DOCX file does not exist: " + docxPath);
        }

        WordprocessingMLPackage wordPackage = WordprocessingMLPackage.load(docxPath.toFile());
        MainDocumentPart mainDocumentPart = wordPackage.getMainDocumentPart();

        appendDocument(mainDocumentPart, wordPackage, "Копия паспорта", passportPath);
        appendDocument(mainDocumentPart, wordPackage, "Копия договора займа", contractPath);

        wordPackage.save(docxPath.toFile());
    }

    private static Path parseOptionalPath(String raw) {
        if (raw == null) {
            return null;
        }

        String trimmed = raw.trim();
        if (trimmed.isEmpty() || "-".equals(trimmed)) {
            return null;
        }

        Path path = Path.of(trimmed).toAbsolutePath().normalize();
        return Files.exists(path) ? path : null;
    }

    private static void appendDocument(
            MainDocumentPart mainDocumentPart,
            WordprocessingMLPackage wordPackage,
            String title,
            Path path
    ) throws Exception {
        if (path == null || !Files.exists(path)) {
            return;
        }

        String lowerPath = path.getFileName().toString().toLowerCase(Locale.ROOT);
        if (lowerPath.endsWith(".pdf")) {
            appendPdf(mainDocumentPart, wordPackage, title, path);
            return;
        }

        byte[] bytes = Files.readAllBytes(path);
        if (bytes.length == 0) {
            return;
        }

        appendPageBreak(mainDocumentPart);
        mainDocumentPart.addObject(createTextParagraph(title));
        appendImage(mainDocumentPart, wordPackage, title, bytes);
    }

    private static void appendPdf(
            MainDocumentPart mainDocumentPart,
            WordprocessingMLPackage wordPackage,
            String title,
            Path path
    ) throws Exception {
        try (PDDocument document = Loader.loadPDF(path.toFile())) {
            PDFRenderer renderer = new PDFRenderer(document);
            renderer.setSubsamplingAllowed(true);

            for (int pageIndex = 0; pageIndex < document.getNumberOfPages(); pageIndex++) {
                if (pageIndex == 0) {
                    appendPageBreak(mainDocumentPart);
                    mainDocumentPart.addObject(createTextParagraph(title));
                } else {
                    appendPageBreak(mainDocumentPart);
                }

                BufferedImage image = renderer.renderImageWithDPI(pageIndex, PDF_DPI, ImageType.RGB);
                try (ByteArrayOutputStream output = new ByteArrayOutputStream()) {
                    ImageIO.write(image, "jpg", output);
                    appendImage(mainDocumentPart, wordPackage, title, output.toByteArray());
                }
                image.flush();
            }
        }
    }

    private static void appendPageBreak(MainDocumentPart mainDocumentPart) {
        P paragraph = WML.createP();
        R run = WML.createR();
        Br pageBreak = WML.createBr();
        pageBreak.setType(STBrType.PAGE);
        run.getContent().add(pageBreak);
        paragraph.getContent().add(run);
        mainDocumentPart.addObject(paragraph);
    }

    private static void appendImage(
            MainDocumentPart mainDocumentPart,
            WordprocessingMLPackage wordPackage,
            String title,
            byte[] imageBytes
    ) throws Exception {
        BinaryPartAbstractImage imagePart = BinaryPartAbstractImage.createImagePart(wordPackage, imageBytes);
        Inline inline = createFittedInline(imagePart, title, imageBytes);

        P paragraph = WML.createP();
        R run = WML.createR();
        run.getContent().add(createDrawing(inline));
        paragraph.getContent().add(run);
        mainDocumentPart.addObject(paragraph);
    }

    private static Inline createFittedInline(
            BinaryPartAbstractImage imagePart,
            String title,
            byte[] imageBytes
    ) throws Exception {
        long docPrId = nextDocPrId++;
        int cnvPrId = nextCNvPrId++;

        try (ByteArrayInputStream inputStream = new ByteArrayInputStream(imageBytes)) {
            BufferedImage image = ImageIO.read(inputStream);
            if (image != null && image.getWidth() > 0 && image.getHeight() > 0) {
                double widthTwips = image.getWidth() * 1440.0d / DEFAULT_IMAGE_DPI;
                double heightTwips = image.getHeight() * 1440.0d / DEFAULT_IMAGE_DPI;

                double scale = Math.min(
                        1.0d,
                        Math.min(
                                ATTACHMENT_IMAGE_MAX_WIDTH_TWIPS / widthTwips,
                                ATTACHMENT_IMAGE_MAX_HEIGHT_TWIPS / heightTwips
                        )
                );

                long cx = Math.round(widthTwips * scale * EMU_PER_TWIP);
                long cy = Math.round(heightTwips * scale * EMU_PER_TWIP);

                if (cx > 0 && cy > 0) {
                    return imagePart.createImageInline(title, title, docPrId, cnvPrId, cx, cy, false);
                }
            }
        }

        return imagePart.createImageInline(
                title,
                title,
                docPrId,
                cnvPrId,
                false,
                ATTACHMENT_IMAGE_MAX_WIDTH_TWIPS
        );
    }

    private static Drawing createDrawing(Inline inline) {
        Drawing drawing = WML.createDrawing();
        drawing.getAnchorOrInline().add(inline);
        return drawing;
    }

    private static P createTextParagraph(String textValue) {
        P paragraph = WML.createP();
        R run = WML.createR();
        run.setRPr(createRunProperties());

        Text text = WML.createText();
        text.setValue(textValue);
        run.getContent().add(text);

        paragraph.getContent().add(run);
        return paragraph;
    }

    private static RPr createRunProperties() {
        RPr properties = WML.createRPr();

        RFonts fonts = WML.createRFonts();
        fonts.setAscii("Times New Roman");
        fonts.setHAnsi("Times New Roman");
        fonts.setCs("Times New Roman");
        properties.setRFonts(fonts);

        HpsMeasure size = WML.createHpsMeasure();
        size.setVal(java.math.BigInteger.valueOf(DOC_FONT_HALF_POINTS));
        properties.setSz(size);

        HpsMeasure complexSize = WML.createHpsMeasure();
        complexSize.setVal(java.math.BigInteger.valueOf(DOC_FONT_HALF_POINTS));
        properties.setSzCs(complexSize);

        return properties;
    }
}
