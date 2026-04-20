package com.helpzaim.refund.bundleanalysis.service;

import org.springframework.stereotype.Service;

import java.util.ArrayList;
import java.util.List;
import java.util.Locale;
import java.util.regex.Matcher;
import java.util.regex.Pattern;

@Service
public class LayoutAndBlockExtractor {

    private static final Pattern KEY_VALUE_PATTERN = Pattern.compile(
            "(?iu)^\\s*([^:\\n]{2,120}?)\\s*[:\\-]\\s*(.+?)\\s*$"
    );
    private static final Pattern INLINE_AMOUNT_FIELD_PATTERN = Pattern.compile(
            "(?iu)^\\s*([^\\n]{2,120}?)\\s+(\\d[\\d\\s]*(?:[.,]\\d{1,2})?)\\s*(?:руб(?:лей|ля|\\.)?|₽|rur)?\\s*$"
    );
    private static final Pattern AMOUNT_LIKE_PATTERN = Pattern.compile(
            "(?iu)\\d[\\d\\s]*(?:[.,]\\d{1,2})?\\s*(?:руб(?:лей|ля|\\.)?|₽|rur)?"
    );

    private static final List<String> MONEY_LABEL_MARKERS = List.of(
            "стоимость",
            "сумма",
            "итого",
            "платеж",
            "премия",
            "взнос",
            "оплата",
            "плата",
            "к возврату",
            "списанных денежных средств"
    );

    private static final List<String> CONTEXT_LABEL_MARKERS = List.of(
            "страх",
            "полис",
            "услуг",
            "услуга",
            "лиценз",
            "пакет",
            "сервис",
            "подписк",
            "кредитный рейтинг",
            "телемед",
            "медицин",
            "юрид",
            "договор",
            "займа",
            "кредита",
            "полная стоимость",
            "общая сумма платежей",
            "ежемесячный платеж",
            "проценты",
            "основной долг"
    );

    public List<String> extract(String text) {
        return extractStructured(text).blocks().stream()
                .map(ExtractedBlock::text)
                .toList();
    }

    public ExtractedLayout extractStructured(String text) {
        if (text == null || text.isBlank()) {
            return new ExtractedLayout(List.of());
        }

        String normalized = text
                .replace('\u00A0', ' ')
                .replace('\u2007', ' ')
                .replace('\u202F', ' ')
                .replace("\r\n", "\n")
                .replace('\r', '\n')
                .replaceAll("[\\t\\x0B\\f]+", " ")
                .replaceAll("\\n{3,}", "\n\n")
                .trim();

        List<ExtractedBlock> blocks = new ArrayList<>();
        int blockIndex = 0;
        for (String chunk : normalized.split("\\n\\s*\\n")) {
            String compact = normalizeInline(chunk);
            if (compact.isBlank()) {
                continue;
            }
            blockIndex++;
            blocks.add(toBlock(blockIndex, compact));
        }

        if (blocks.isEmpty()) {
            blocks.add(toBlock(1, normalizeInline(normalized)));
        }

        return new ExtractedLayout(List.copyOf(blocks));
    }

    private ExtractedBlock toBlock(int blockIndex, String blockText) {
        List<ExtractedLine> lines = new ArrayList<>();
        List<String> rawLines = blockText.lines()
                .map(this::normalizeInline)
                .filter(line -> !line.isBlank())
                .toList();

        String blockLabel = inferBlockLabel(rawLines);
        for (int lineIndex = 0; lineIndex < rawLines.size(); lineIndex++) {
            String line = rawLines.get(lineIndex);
            lines.add(toLine(blockIndex, lineIndex + 1, line, blockLabel));
        }

        String joinedText = String.join("\n", rawLines);
        boolean tableLike = lines.stream().filter(ExtractedLine::keyValueLine).count() >= 2;

        return new ExtractedBlock(
                "block-" + blockIndex,
                blockIndex,
                joinedText,
                blockLabel,
                tableLike,
                List.copyOf(lines)
        );
    }

    private ExtractedLine toLine(int blockIndex, int lineIndex, String lineText, String blockLabel) {
        String normalizedLine = normalizeInline(lineText);
        String fieldLabel = null;
        String fieldValue = null;
        boolean keyValueLine = false;

        Matcher keyValueMatcher = KEY_VALUE_PATTERN.matcher(normalizedLine);
        if (keyValueMatcher.matches()) {
            fieldLabel = normalizeInline(keyValueMatcher.group(1));
            fieldValue = normalizeInline(keyValueMatcher.group(2));
            keyValueLine = true;
        } else {
            Matcher inlineAmountMatcher = INLINE_AMOUNT_FIELD_PATTERN.matcher(normalizedLine);
            if (inlineAmountMatcher.matches()) {
                fieldLabel = normalizeInline(inlineAmountMatcher.group(1));
                fieldValue = normalizeInline(inlineAmountMatcher.group(2));
                keyValueLine = true;
            }
        }

        boolean amountLike = AMOUNT_LIKE_PATTERN.matcher(normalizedLine).find();
        String labelContext = normalizeForMatch((fieldLabel == null ? "" : fieldLabel) + " " + (blockLabel == null ? "" : blockLabel));
        boolean amountBearing = amountLike && (
                hasAny(labelContext, MONEY_LABEL_MARKERS)
                        || hasAny(labelContext, CONTEXT_LABEL_MARKERS)
                        || hasAny(normalizeForMatch(normalizedLine), MONEY_LABEL_MARKERS)
                        || hasAny(normalizeForMatch(normalizedLine), CONTEXT_LABEL_MARKERS)
                        || normalizedLine.toLowerCase(Locale.ROOT).contains("руб")
                        || normalizedLine.contains("₽")
        );

        return new ExtractedLine(
                "line-" + blockIndex + "-" + lineIndex,
                lineIndex,
                normalizedLine,
                fieldLabel,
                fieldValue,
                keyValueLine,
                amountLike,
                amountBearing
        );
    }

    private String inferBlockLabel(List<String> lines) {
        if (lines.isEmpty()) {
            return null;
        }
        String firstLine = lines.get(0);
        String normalizedFirstLine = normalizeForMatch(firstLine);
        boolean firstLineLooksLikeStandaloneHeading = !AMOUNT_LIKE_PATTERN.matcher(firstLine).find()
                && firstLine.length() <= 120
                && (lines.size() == 1 || !KEY_VALUE_PATTERN.matcher(firstLine).matches());

        if (firstLineLooksLikeStandaloneHeading && hasAny(normalizedFirstLine, CONTEXT_LABEL_MARKERS)) {
            return firstLine;
        }

        return null;
    }

    private boolean hasAny(String haystack, List<String> needles) {
        return needles.stream().anyMatch(haystack::contains);
    }

    private String normalizeForMatch(String value) {
        if (value == null || value.isBlank()) {
            return "";
        }
        return value.replace('Ё', 'Е')
                .replace('ё', 'е')
                .toLowerCase(Locale.ROOT);
    }

    private String normalizeInline(String value) {
        if (value == null || value.isBlank()) {
            return "";
        }
        return value
                .replace('\u00A0', ' ')
                .replace('\u2007', ' ')
                .replace('\u202F', ' ')
                .replaceAll(" +", " ")
                .trim();
    }

    public record ExtractedLayout(List<ExtractedBlock> blocks) {
    }

    public record ExtractedBlock(
            String id,
            int blockIndex,
            String text,
            String blockLabel,
            boolean tableLike,
            List<ExtractedLine> lines
    ) {
    }

    public record ExtractedLine(
            String id,
            int lineIndex,
            String text,
            String fieldLabel,
            String fieldValue,
            boolean keyValueLine,
            boolean amountLike,
            boolean amountBearing
    ) {
    }
}
