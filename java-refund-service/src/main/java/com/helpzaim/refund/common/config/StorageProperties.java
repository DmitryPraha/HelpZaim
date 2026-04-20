package com.helpzaim.refund.common.config;

import org.springframework.boot.context.properties.ConfigurationProperties;

@ConfigurationProperties(prefix = "app.storage")
public class StorageProperties {

    private String uploadDir = "storage/uploads";
    private String generatedDir = "storage/generated";

    public String getUploadDir() {
        return uploadDir;
    }

    public void setUploadDir(String uploadDir) {
        this.uploadDir = uploadDir;
    }

    public String getGeneratedDir() {
        return generatedDir;
    }

    public void setGeneratedDir(String generatedDir) {
        this.generatedDir = generatedDir;
    }
}
