package com.helpzaim.refund.bundleanalysis.service;

import com.helpzaim.refund.bundleanalysis.model.BundleAnalysisResult;
import com.helpzaim.refund.bundleanalysis.model.BundleDocumentInput;

import java.util.List;
import java.util.Map;

public interface DocumentBundleAnalysisService {

    BundleAnalysisResult analyze(List<BundleDocumentInput> documents);

    Map<String, Object> toPayload(BundleAnalysisResult result);
}
