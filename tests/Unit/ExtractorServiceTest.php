<?php

namespace Tests\Unit;

use App\Models\Upload;
use App\Services\ExtractorService;
use App\Services\ImageOcrService;
use App\Services\JavaExtractionBridgeService;
use App\Services\PdfPageRenderService;
use App\Services\PrivateStorageService;
use PHPUnit\Framework\MockObject\MockObject;
use Tests\TestCase;

class ExtractorServiceTest extends TestCase
{
    public function test_it_deduplicates_pdf_text_fragments_when_root_and_stream_repeat_the_same_text(): void
    {
        config()->set('security.document_analysis.java_bridge.allow_php_fallback', true);

        $pdfBase = tempnam(sys_get_temp_dir(), 'helpzaim_pdf_dedupe_');
        $pdfPath = $pdfBase.'.pdf';

        file_put_contents($pdfPath, "%PDF-1.4\n1 0 obj\n<< /Type /Catalog >>\nstream\n(Договор № 24-03-1158)\n(ООО МФК TEST COMPANY)\n(Страховой пакет 1490 руб)\n(Услуга уведомлений 690 руб)\nendstream\nendobj\n%%EOF");

        /** @var JavaExtractionBridgeService&MockObject $javaExtraction */
        $javaExtraction = $this->createMock(JavaExtractionBridgeService::class);
        $javaExtraction->expects($this->once())
            ->method('extractFromAbsolutePath')
            ->with($pdfPath)
            ->willReturn([
                'status' => Upload::STATUS_FAILED,
                'reason' => 'bridge disabled in test',
            ]);

        /** @var ImageOcrService&MockObject $ocr */
        $ocr = $this->createMock(ImageOcrService::class);
        $ocr->expects($this->never())->method('extract');

        /** @var PrivateStorageService&MockObject $storage */
        $storage = $this->createMock(PrivateStorageService::class);

        /** @var PdfPageRenderService&MockObject $pdfPages */
        $pdfPages = $this->createMock(PdfPageRenderService::class);
        $pdfPages->expects($this->never())->method('render');

        $service = new ExtractorService($javaExtraction, $ocr, $storage, $pdfPages);

        $result = $service->extractFromAbsolutePath($pdfPath);

        $this->assertSame(Upload::STATUS_COMPLETED, $result['status']);
        $this->assertSame(1, substr_count((string) $result['extracted_text'], 'Страховой пакет 1490 руб'));
        $this->assertSame(1, substr_count((string) $result['extracted_text'], 'Услуга уведомлений 690 руб'));

        @unlink($pdfBase);
        @unlink($pdfPath);
    }

    public function test_it_uses_multipage_pdf_ocr_when_raw_pdf_text_is_unreadable(): void
    {
        config()->set('security.document_analysis.java_bridge.allow_php_fallback', true);

        $pdfBase = tempnam(sys_get_temp_dir(), 'helpzaim_pdf_');
        $pdfPath = $pdfBase.'.pdf';
        $renderDirectory = sys_get_temp_dir().DIRECTORY_SEPARATOR.'helpzaim_render_test_'.bin2hex(random_bytes(6));
        mkdir($renderDirectory, 0775, true);
        $pageOne = $renderDirectory.DIRECTORY_SEPARATOR.'page-001.png';
        $pageTwo = $renderDirectory.DIRECTORY_SEPARATOR.'page-002.png';

        file_put_contents($pdfPath, "%PDF-1.7\nstream\nx\x9c+\xe4\x02\x00\x00\x00\xff\xff\nendstream\n%%EOF");
        file_put_contents($pageOne, 'fake-page-1');
        file_put_contents($pageTwo, 'fake-page-2');

        /** @var JavaExtractionBridgeService&MockObject $javaExtraction */
        $javaExtraction = $this->createMock(JavaExtractionBridgeService::class);
        $javaExtraction->expects($this->once())
            ->method('extractFromAbsolutePath')
            ->with($pdfPath)
            ->willReturn([
                'status' => Upload::STATUS_FAILED,
                'reason' => 'bridge disabled in test',
            ]);

        /** @var PrivateStorageService&MockObject $storage */
        $storage = $this->createMock(PrivateStorageService::class);

        /** @var PdfPageRenderService&MockObject $pdfPages */
        $pdfPages = $this->createMock(PdfPageRenderService::class);
        $pdfPages->expects($this->once())
            ->method('render')
            ->willReturn([
                'directory' => $renderDirectory,
                'pages' => [$pageOne, $pageTwo],
            ]);
        $pdfPages->expects($this->once())
            ->method('cleanup')
            ->with($renderDirectory);

        /** @var ImageOcrService&MockObject $ocr */
        $ocr = $this->createMock(ImageOcrService::class);
        $ocr->expects($this->exactly(2))
            ->method('extract')
            ->willReturnOnConsecutiveCalls(
                'Договор № OCR-1 Страховой пакет 1490 руб',
                'ООО МФК TEST COMPANY и услуга уведомлений 690 руб'
            );

        $service = new ExtractorService($javaExtraction, $ocr, $storage, $pdfPages);

        $result = $service->extractFromAbsolutePath($pdfPath);

        $this->assertSame(Upload::STATUS_COMPLETED, $result['status']);
        $this->assertNull($result['reason']);
        $this->assertIsString($result['extracted_text']);
        $this->assertSame('ocr', $result['analysis_source']);
        $this->assertSame(2, $result['ocr_page_count']);
        $this->assertStringContainsString('OCR-1', $result['extracted_text']);

        @unlink($pdfBase);
        @unlink($pdfPath);
        @unlink($pageOne);
        @unlink($pageTwo);
        @rmdir($renderDirectory);
    }
}
