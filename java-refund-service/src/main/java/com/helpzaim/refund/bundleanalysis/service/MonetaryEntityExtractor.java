package com.helpzaim.refund.bundleanalysis.service;

import org.springframework.stereotype.Service;

import java.util.ArrayList;
import java.util.LinkedHashSet;
import java.util.List;
import java.util.Locale;
import java.util.Set;
import java.util.regex.Matcher;
import java.util.regex.Pattern;

@Service
public class MonetaryEntityExtractor {

    private static final Pattern AMOUNT_PATTERN = Pattern.compile(
            "(?iu)(\\d[\\d\\s]{0,18}(?:[.,]\\d{1,2})?)\\s*(?:\\([^)]{1,120}\\))?\\s*(руб(?:лей|ля|\\.)?|₽|RUR)?"
    );
    private static final List<String> MONEY_OR_STOP_LABEL_MARKERS = List.of(
            "стоимость",
            "сумма",
            "итого",
            "оплата",
            "платеж",
            "премия",
            "взнос",
            "к возврату",
            "списан",
            "лиценз",
            "пакет",
            "сервис",
            "услуг",
            "услуга",
            "страх",
            "полис",
            "программ",
            "доктор",
            "ключ",
            "виртуальн",
            "cashmed",
            "call4life",
            "заем",
            "кредит",
            "лимит кредитования",
            "кредитный лимит",
            "полная стоимость",
            "общая сумма платежей",
            "ежемесячный платеж",
            "проценты",
            "процентная ставка",
            "процентов годовых",
            "основной долг",
            "страховая сумма",
            "страховая выплата",
            "размер страховых выплат",
            "срок действия лицензии",
            "срок страхования",
            "территория действия",
            "тариф",
            "тарифному плану"
    );

    public ExtractionBatchResult extract(String sourceFileName, List<String> blocks) {
        LayoutAndBlockExtractor.ExtractedLayout syntheticLayout = new LayoutAndBlockExtractor.ExtractedLayout(
                blocks == null
                        ? List.of()
                        : java.util.stream.IntStream.range(0, blocks.size())
                        .mapToObj(index -> new LayoutAndBlockExtractor.ExtractedBlock(
                                "block-" + (index + 1),
                                index + 1,
                                blocks.get(index),
                                null,
                                false,
                                List.of(new LayoutAndBlockExtractor.ExtractedLine(
                                        "line-" + (index + 1) + "-1",
                                        1,
                                        blocks.get(index),
                                        null,
                                        null,
                                        false,
                                        true,
                                        true
                                ))
                        ))
                        .toList()
        );
        return extract(sourceFileName, syntheticLayout);
    }

    public ExtractionBatchResult extract(String sourceFileName, LayoutAndBlockExtractor.ExtractedLayout layout) {
        List<ExtractedAmount> results = new ArrayList<>();
        List<String> warnings = new ArrayList<>();
        Set<String> seen = new LinkedHashSet<>();

        if (layout == null || layout.blocks().isEmpty()) {
            return new ExtractionBatchResult(List.of(), List.of());
        }

        for (LayoutAndBlockExtractor.ExtractedBlock block : layout.blocks()) {
            List<LayoutAndBlockExtractor.ExtractedLine> lines = block.lines();

            for (int lineIndex = 0; lineIndex < lines.size(); lineIndex++) {
                LayoutAndBlockExtractor.ExtractedLine line = lines.get(lineIndex);
                String lineText = line.text();
                if (!shouldInspectLine(block, lines, lineIndex)) {
                    continue;
                }

                Matcher matcher = AMOUNT_PATTERN.matcher(lineText);
                while (matcher.find()) {
                    ExtractedAmount extractedAmount = buildExtractedAmount(
                            sourceFileName,
                            block,
                            lines,
                            lineIndex,
                            line,
                            matcher,
                            warnings
                    );
                    if (extractedAmount == null) {
                        continue;
                    }

                    String dedupKey = extractedAmount.pageNumber() + "|" + extractedAmount.normalizedValue() + "|"
                            + normalize(extractedAmount.rawText()) + "|" + normalize(extractedAmount.blockId());
                    if (seen.add(dedupKey)) {
                        results.add(extractedAmount);
                    }
                }
            }
        }

        return new ExtractionBatchResult(List.copyOf(results), List.copyOf(warnings));
    }

    private ExtractedAmount buildExtractedAmount(
            String sourceFileName,
            LayoutAndBlockExtractor.ExtractedBlock block,
            List<LayoutAndBlockExtractor.ExtractedLine> lines,
            int lineIndex,
            LayoutAndBlockExtractor.ExtractedLine line,
            Matcher matcher,
            List<String> warnings
    ) {
        String lineText = line.text();
        int start = Math.max(0, matcher.start() - 90);
        int end = Math.min(lineText.length(), matcher.end() + 90);
        String rawValue = matcher.group(1);
        String contextWindow = buildContextWindow(block, lines, lineIndex, line, lineText.substring(start, end));

        SafeNumericFieldParser.ParseOutcome parsed = SafeNumericFieldParser.parseMoney(
                matcher.group(0),
                rawValue,
                contextWindow,
                sourceFileName,
                block.blockIndex(),
                line.fieldLabel() == null ? "amount_candidate" : line.fieldLabel(),
                "monetary_entity_extraction"
        );
        if (parsed.warning() != null && !parsed.warning().isBlank()) {
            warnings.add(parsed.warning());
        }
        Integer normalizedValue = parsed.normalizedRubles();
        if (normalizedValue == null || normalizedValue <= 0) {
            return null;
        }

        if (looksLikeDate(lineText, matcher.start(), matcher.end()) || looksLikeLicenseNumber(lineText, matcher.start(), matcher.end())) {
            return null;
        }

        String before = lineText.substring(start, matcher.start()).trim();
        String after = lineText.substring(matcher.end(), end).trim();
        String blockId = block.id() + ":" + line.id() + ":offset-" + matcher.start();

        return new ExtractedAmount(
                blockId,
                matcher.group(0),
                rawValue,
                normalizedValue,
                contextWindow,
                before,
                after,
                block.blockIndex()
        );
    }

    private String buildContextWindow(
            LayoutAndBlockExtractor.ExtractedBlock block,
            List<LayoutAndBlockExtractor.ExtractedLine> lines,
            int lineIndex,
            LayoutAndBlockExtractor.ExtractedLine line,
            String matchedWindow
    ) {
        StringBuilder context = new StringBuilder();
        if (block.blockLabel() != null && !block.blockLabel().isBlank()) {
            context.append(block.blockLabel()).append('\n');
        }
        if (line.fieldLabel() != null && !line.fieldLabel().isBlank()) {
            context.append(line.fieldLabel()).append(": ");
        }
        context.append(line.text());

        for (int index = Math.max(0, lineIndex - 2); index < lineIndex; index++) {
            LayoutAndBlockExtractor.ExtractedLine previous = lines.get(index);
            if (!previous.text().isBlank()) {
                context.insert(0, previous.text() + '\n');
            }
        }
        if (!matchedWindow.isBlank() && !context.toString().contains(matchedWindow)) {
            context.append('\n').append(matchedWindow);
        }

        return context.toString().trim();
    }

    private boolean shouldInspectLine(
            LayoutAndBlockExtractor.ExtractedBlock block,
            List<LayoutAndBlockExtractor.ExtractedLine> lines,
            int lineIndex
    ) {
        LayoutAndBlockExtractor.ExtractedLine line = lines.get(lineIndex);
        if (!line.amountLike()) {
            return false;
        }

        if (line.amountBearing() || line.keyValueLine() || block.tableLike()) {
            return true;
        }

        String lineText = normalize(line.text());
        if (containsMarker(lineText)) {
            return true;
        }

        if (block.blockLabel() != null && containsMarker(normalize(block.blockLabel()))) {
            return true;
        }

        for (int index = Math.max(0, lineIndex - 2); index <= Math.min(lines.size() - 1, lineIndex + 2); index++) {
            if (index == lineIndex) {
                continue;
            }
            if (containsMarker(normalize(lines.get(index).text()))) {
                return true;
            }
        }

        return false;
    }

    private boolean containsMarker(String text) {
        return MONEY_OR_STOP_LABEL_MARKERS.stream().anyMatch(text::contains)
                || text.contains("руб")
                || text.contains("₽");
    }

    private String normalize(String value) {
        if (value == null || value.isBlank()) {
            return "";
        }
        return value.replace('Ё', 'Е')
                .replace('ё', 'е')
                .toLowerCase(Locale.ROOT);
    }

    private boolean looksLikeDate(String block, int start, int end) {
        int left = Math.max(0, start - 3);
        int right = Math.min(block.length(), end + 3);
        String window = block.substring(left, right);
        return window.matches(".*\\d{2}[./-]\\d{2}[./-]\\d{2,4}.*");
    }

    private boolean looksLikeLicenseNumber(String block, int start, int end) {
        String context = block.substring(Math.max(0, start - 20), Math.min(block.length(), end + 20)).toLowerCase();
        return context.contains("№") || context.contains("номер лицензи");
    }

    public record ExtractedAmount(
            String blockId,
            String rawText,
            String rawValue,
            Integer normalizedValue,
            String contextText,
            String nearbyTextBefore,
            String nearbyTextAfter,
            int pageNumber
    ) {
    }

    public record ExtractionBatchResult(
            List<ExtractedAmount> amounts,
            List<String> warnings
    ) {
    }
}
