package com.helpzaim.refund.api.controller;

import com.helpzaim.refund.api.dto.InternalHealthResponse;
import org.springframework.web.bind.annotation.GetMapping;
import org.springframework.web.bind.annotation.RequestMapping;
import org.springframework.web.bind.annotation.RestController;

@RestController
@RequestMapping("/api/v1/internal/health")
public class InternalHealthController {

    @GetMapping
    public InternalHealthResponse health() {
        return new InternalHealthResponse("UP");
    }
}
