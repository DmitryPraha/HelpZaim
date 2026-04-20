<?php

namespace App\Services;

use RuntimeException;
use Symfony\Component\Process\Process;

class ImageOcrService
{
    private ?bool $tesseractAvailable = null;

    public function extract(string $path): string
    {
        if (! is_file($path)) {
            throw new RuntimeException('Изображение для OCR не найдено во внутреннем хранилище.');
        }

        if (! $this->isTesseractAvailable()) {
            throw new RuntimeException('Tesseract OCR не установлен в системе. Установите движок, чтобы анализировать JPG/PNG.');
        }

        $text = $this->bestEffortOcr($path);

        $text = $this->cleanup($text);

        if ($text === '') {
            throw new RuntimeException('OCR не распознал читаемый текст на изображении. Попробуйте более чёткий скан или PDF.');
        }

        return $text;
    }

    private function bestEffortOcr(string $path): string
    {
        $attempts = [
            ['lang' => 'rus+eng', 'psm' => 6],
            ['lang' => 'rus+eng', 'psm' => 4],
            ['lang' => 'rus+eng', 'psm' => 11],
            ['lang' => 'rus+eng', 'psm' => 3],
            ['lang' => 'eng', 'psm' => 6],
        ];

        $bestText = '';
        $bestScore = 0.0;

        foreach ($attempts as $attempt) {
            $candidate = $this->tryRunTesseract($path, (string) $attempt['lang'], (int) $attempt['psm']);
            if (! is_string($candidate)) {
                continue;
            }

            $candidate = $this->cleanup($candidate);
            if ($candidate === '') {
                continue;
            }

            $score = $this->scoreText($candidate);
            if ($score > $bestScore) {
                $bestScore = $score;
                $bestText = $candidate;
            }

            if ($score >= 0.42 && mb_strlen($candidate) >= 120) {
                return $candidate;
            }
        }

        return $bestText;
    }

    private function isTesseractAvailable(): bool
    {
        if ($this->tesseractAvailable !== null) {
            return $this->tesseractAvailable;
        }

        $process = new Process(['tesseract', '--version']);
        $process->setTimeout(max(1, (int) config('security.document_analysis.ocr_timeout_seconds', 20)));
        $process->run();

        $this->tesseractAvailable = $process->isSuccessful();

        return $this->tesseractAvailable;
    }

    private function tryRunTesseract(string $path, string $language, int $psm): ?string
    {
        $process = new Process([
            'tesseract',
            $path,
            'stdout',
            '-l',
            $language,
            '--psm',
            (string) $psm,
            '--dpi',
            '300',
        ]);
        $process->setTimeout(max(1, (int) config('security.document_analysis.ocr_timeout_seconds', 20)));
        $process->run();

        if (! $process->isSuccessful()) {
            return null;
        }

        return $process->getOutput();
    }

    private function scoreText(string $text): float
    {
        $length = max(1, mb_strlen($text));
        $lettersAndDigits = preg_match_all('/[\p{L}\p{N}]/u', $text);
        $noise = preg_match_all('/[^\p{L}\p{N}\s\.,:;()\/№«»"\'\-]/u', $text);
        $signal = preg_match('/(?:договор|займ|кредит|инн|огрн|страхов|руб|₽)/iu', $text) === 1 ? 0.12 : 0.0;

        $alphaRatio = $lettersAndDigits / $length;
        $noiseRatio = $noise / $length;

        return max(0.0, $alphaRatio - ($noiseRatio * 0.9) + $signal);
    }

    private function cleanup(string $text): string
    {
        $text = preg_replace('/\s+/u', ' ', $text) ?? '';
        $text = trim($text);

        if ($text === '') {
            return '';
        }

        return mb_substr($text, 0, 12000);
    }
}
