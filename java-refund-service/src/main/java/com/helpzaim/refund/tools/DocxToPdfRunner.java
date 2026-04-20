package com.helpzaim.refund.tools;

import org.docx4j.Docx4J;
import org.docx4j.openpackaging.packages.WordprocessingMLPackage;

import java.io.OutputStream;
import java.nio.file.Files;
import java.nio.file.Path;

public final class DocxToPdfRunner {

    private DocxToPdfRunner() {
    }

    public static void main(String[] args) throws Exception {
        String input = System.getProperty("helpzaim.input");
        if (input == null || input.isBlank()) {
            input = args.length > 0 ? args[0] : "";
        }

        String output = System.getProperty("helpzaim.output");
        if (output == null || output.isBlank()) {
            output = args.length > 1 ? args[1] : "";
        }

        if (input.isBlank() || output.isBlank()) {
            throw new IllegalArgumentException("Usage: DocxToPdfRunner <input-docx> <output-pdf>");
        }

        Path inputPath = Path.of(input).toAbsolutePath().normalize();
        Path outputPath = Path.of(output).toAbsolutePath().normalize();

        Files.createDirectories(outputPath.getParent());

        WordprocessingMLPackage wordPackage = WordprocessingMLPackage.load(inputPath.toFile());
        try (OutputStream outputStream = Files.newOutputStream(outputPath)) {
            try {
                Docx4J.toPDF(wordPackage, outputStream);
            } catch (Exception ex) {
                outputStream.flush();

                if (! Files.isRegularFile(outputPath) || Files.size(outputPath) <= 0L) {
                    throw ex;
                }
            }
        }
    }
}
