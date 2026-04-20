package com.helpzaim.refund.textextraction.service;

import com.helpzaim.refund.textextraction.model.OcrBatchResult;

import java.awt.image.BufferedImage;
import java.nio.file.Path;
import java.util.List;

public interface OcrService {
    OcrBatchResult recognizeImageFile(Path filePath);

    OcrBatchResult recognizeImages(List<BufferedImage> images);
}
