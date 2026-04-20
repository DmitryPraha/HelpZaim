package com.helpzaim.refund;

import org.springframework.boot.SpringApplication;
import org.springframework.boot.autoconfigure.SpringBootApplication;
import org.springframework.boot.context.properties.EnableConfigurationProperties;
import org.springframework.scheduling.annotation.EnableAsync;
import com.helpzaim.refund.common.config.StorageProperties;

@EnableAsync
@EnableConfigurationProperties(StorageProperties.class)
@SpringBootApplication
public class RefundServiceApplication {

    public static void main(String[] args) {
        SpringApplication.run(RefundServiceApplication.class, args);
    }
}
