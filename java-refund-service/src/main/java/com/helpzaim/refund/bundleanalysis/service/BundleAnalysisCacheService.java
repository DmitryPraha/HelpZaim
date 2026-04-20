package com.helpzaim.refund.bundleanalysis.service;

import com.helpzaim.refund.bundleanalysis.model.BundleAnalysisResult;
import com.helpzaim.refund.bundleanalysis.model.BundleDocumentInput;
import org.springframework.stereotype.Service;

import java.io.IOException;
import java.nio.file.Files;
import java.nio.file.Path;
import java.nio.file.attribute.FileTime;
import java.security.MessageDigest;
import java.util.HexFormat;
import java.util.List;
import java.util.Map;
import java.util.concurrent.ConcurrentHashMap;
import java.util.function.Supplier;

@Service
public class BundleAnalysisCacheService {

    private final Map<String, BundleAnalysisResult> cache = new ConcurrentHashMap<>();

    public BundleAnalysisResult getOrCompute(List<BundleDocumentInput> documents, Supplier<BundleAnalysisResult> supplier) {
        String signature = signature(documents);
        return cache.computeIfAbsent(signature, key -> supplier.get());
    }

    public void invalidate(List<BundleDocumentInput> documents) {
        cache.remove(signature(documents));
    }

    private String signature(List<BundleDocumentInput> documents) {
        try {
            MessageDigest digest = MessageDigest.getInstance("SHA-256");
            for (BundleDocumentInput document : documents) {
                update(digest, document.originalName());
                update(digest, document.mimeType());
                update(digest, document.roleKey());
                update(digest, document.roleLabel());
                update(digest, document.storagePath());

                if (document.storagePath() != null && !document.storagePath().isBlank()) {
                    Path path = Path.of(document.storagePath());
                    if (Files.exists(path)) {
                        update(digest, String.valueOf(Files.size(path)));
                        FileTime modifiedAt = Files.getLastModifiedTime(path);
                        update(digest, String.valueOf(modifiedAt.toMillis()));
                    }
                }
            }
            return HexFormat.of().formatHex(digest.digest());
        } catch (Exception exception) {
            throw new IllegalStateException("Failed to build bundle cache signature", exception);
        }
    }

    private void update(MessageDigest digest, String value) throws IOException {
        digest.update((value == null ? "" : value).getBytes(java.nio.charset.StandardCharsets.UTF_8));
        digest.update((byte) 0);
    }
}
