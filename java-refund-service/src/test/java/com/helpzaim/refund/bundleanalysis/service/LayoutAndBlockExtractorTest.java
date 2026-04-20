package com.helpzaim.refund.bundleanalysis.service;

import org.junit.jupiter.api.Test;

import static org.junit.jupiter.api.Assertions.assertEquals;
import static org.junit.jupiter.api.Assertions.assertFalse;
import static org.junit.jupiter.api.Assertions.assertNotNull;
import static org.junit.jupiter.api.Assertions.assertTrue;

class LayoutAndBlockExtractorTest {

    @Test
    void test_it_extracts_field_like_lines_and_block_label_from_text() {
        LayoutAndBlockExtractor extractor = new LayoutAndBlockExtractor();

        LayoutAndBlockExtractor.ExtractedLayout layout = extractor.extractStructured("""
                Лицензия Velstar VIP
                Стоимость лицензии: 8991 руб.
                Номер лицензии: 7125000135
                """);

        assertEquals(1, layout.blocks().size());

        LayoutAndBlockExtractor.ExtractedBlock block = layout.blocks().get(0);
        assertEquals("Лицензия Velstar VIP", block.blockLabel());
        assertEquals(3, block.lines().size());
        assertTrue(block.tableLike());

        LayoutAndBlockExtractor.ExtractedLine amountLine = block.lines().get(1);
        assertEquals("Стоимость лицензии", amountLine.fieldLabel());
        assertTrue(amountLine.keyValueLine());
        assertTrue(amountLine.amountLike());
        assertTrue(amountLine.amountBearing());

        LayoutAndBlockExtractor.ExtractedLine identifierLine = block.lines().get(2);
        assertEquals("Номер лицензии", identifierLine.fieldLabel());
        assertTrue(identifierLine.keyValueLine());
        assertTrue(identifierLine.amountLike());
    }

    @Test
    void test_it_detects_table_like_blocks_with_multiple_key_value_lines() {
        LayoutAndBlockExtractor extractor = new LayoutAndBlockExtractor();

        LayoutAndBlockExtractor.ExtractedLayout layout = extractor.extractStructured("""
                Стоимость лицензии: 8991 руб.
                Общая сумма платежей заемщика: 29058.63 руб.
                """);

        LayoutAndBlockExtractor.ExtractedBlock block = layout.blocks().get(0);
        assertTrue(block.tableLike());
        assertNotNull(block.lines().get(0).fieldLabel());
        assertNotNull(block.lines().get(1).fieldLabel());
    }
}
