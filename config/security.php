<?php

$documentAnalysisDriver = (($_ENV['APP_ENV'] ?? $_SERVER['APP_ENV'] ?? '') === 'testing')
    ? 'local'
    : env('DOCUMENT_ANALYSIS_DRIVER', 'local');

$appEnv = (string) env('APP_ENV', 'production');
$isLocalLike = in_array($appEnv, ['local', 'testing'], true);

return [
    'owner' => [
        'service_requires_admin' => $appEnv === 'testing'
            ? false
            : env('OWNER_SERVICE_REQUIRES_ADMIN', ! $isLocalLike ? true : false),
        'allow_public_registration' => $appEnv === 'testing'
            ? true
            : env('OWNER_ALLOW_PUBLIC_REGISTRATION', false),
        'admin_email' => trim((string) env('OWNER_ADMIN_EMAIL', '')),
        'public_name' => trim((string) env('OWNER_PUBLIC_NAME', '')),
        'contact_email' => trim((string) env('OWNER_CONTACT_EMAIL', '')),
        'contact_phone' => trim((string) env('OWNER_CONTACT_PHONE', '')),
        'contact_telegram' => trim((string) env('OWNER_CONTACT_TELEGRAM', '@vozvratmfo')),
        'quick_test_bot_telegram' => trim((string) env('OWNER_QUICK_TEST_BOT_TELEGRAM', '@vozvrat_uslug_bot')),
        'channel_telegram_url' => trim((string) env('OWNER_CHANNEL_TELEGRAM_URL', 'https://t.me/s/vozvrat_deneg_online')),
        'specialties' => [
            'microloans' => 'микрозаймы и навязанные услуги',
            'mortgage' => 'ипотека и возврат страховок',
        ],
    ],
    'upload_access' => [
        'ttl_minutes' => env('UPLOAD_ACCESS_TTL_MINUTES', 720),
        'rotate_after_minutes' => env('UPLOAD_ACCESS_ROTATE_AFTER_MINUTES', 180),
    ],
    'signed_urls' => [
        'download_ttl_minutes' => env('SIGNED_DOWNLOAD_TTL_MINUTES', 15),
    ],
    'downloads' => [
        'require_signed_route' => env('DOWNLOAD_REQUIRE_SIGNED_ROUTE', true),
        'require_one_time_token' => env('DOWNLOAD_REQUIRE_ONE_TIME_TOKEN', true),
        'artifact_policies' => [
            'statement_pdf' => [
                'max_downloads' => env('DOWNLOAD_STATEMENT_PDF_MAX_DOWNLOADS', 1),
                'delivery_mode' => 'signed_one_time_stream',
            ],
            'statement_docx' => [
                'max_downloads' => env('DOWNLOAD_STATEMENT_DOCX_MAX_DOWNLOADS', 1),
                'delivery_mode' => 'signed_one_time_stream',
            ],
            'instruction_pdf' => [
                'max_downloads' => env('DOWNLOAD_INSTRUCTION_PDF_MAX_DOWNLOADS', 1),
                'delivery_mode' => 'signed_one_time_stream',
            ],
            'instruction_docx' => [
                'max_downloads' => env('DOWNLOAD_INSTRUCTION_DOCX_MAX_DOWNLOADS', 1),
                'delivery_mode' => 'signed_one_time_stream',
            ],
            'contract_pdf' => [
                'max_downloads' => env('DOWNLOAD_CONTRACT_PDF_MAX_DOWNLOADS', 1),
                'delivery_mode' => 'signed_one_time_stream',
            ],
        ],
    ],
    'analysis_confidence' => [
        'high_threshold' => env('ANALYSIS_CONFIDENCE_HIGH_THRESHOLD', 0.78),
        'medium_threshold' => env('ANALYSIS_CONFIDENCE_MEDIUM_THRESHOLD', 0.52),
        'low_threshold' => env('ANALYSIS_CONFIDENCE_LOW_THRESHOLD', 0.0),
        'require_review_below' => env('ANALYSIS_CONFIDENCE_REQUIRE_REVIEW_BELOW', 0.52),
    ],
    'rate_limits' => [
        'upload_form_per_minute' => env('RATE_LIMIT_UPLOAD_FORM_PER_MINUTE', $isLocalLike ? 120 : 10),
        'upload_flow_per_minute' => env('RATE_LIMIT_UPLOAD_FLOW_PER_MINUTE', $isLocalLike ? 600 : 90),
        'upload_status_poll_per_minute' => env('RATE_LIMIT_UPLOAD_STATUS_POLL_PER_MINUTE', $isLocalLike ? 1800 : 600),
        'downloads_per_minute' => env('RATE_LIMIT_DOWNLOADS_PER_MINUTE', $isLocalLike ? 120 : 30),
        'java_cases_create_per_minute' => env('RATE_LIMIT_JAVA_CASES_CREATE_PER_MINUTE', $isLocalLike ? 60 : 5),
        'java_cases_write_per_minute' => env('RATE_LIMIT_JAVA_CASES_WRITE_PER_MINUTE', $isLocalLike ? 200 : 20),
        'java_cases_read_per_minute' => env('RATE_LIMIT_JAVA_CASES_READ_PER_MINUTE', $isLocalLike ? 600 : 60),
    ],
    'queue' => [
        'connection' => env('SECURITY_QUEUE_CONNECTION', env('QUEUE_CONNECTION', 'database')),
        'analysis_queue' => env(
            'SECURITY_ANALYSIS_QUEUE',
            in_array(env('APP_ENV', 'production'), ['local', 'testing'], true) ? 'default' : 'document-analysis'
        ),
        'generation_queue' => env(
            'SECURITY_GENERATION_QUEUE',
            in_array(env('APP_ENV', 'production'), ['local', 'testing'], true) ? 'default' : 'document-generation'
        ),
        'inline_processing_for_local' => env('SECURITY_INLINE_PROCESSING_LOCAL', $isLocalLike),
        'inline_package_prepare_for_local' => env('SECURITY_INLINE_PACKAGE_PREPARE_LOCAL', $isLocalLike),
        'auto_kick_worker_for_local' => env('SECURITY_AUTO_KICK_WORKER_LOCAL', $isLocalLike),
        'local_processing_stale_after_seconds' => env('SECURITY_LOCAL_PROCESSING_STALE_AFTER_SECONDS', 420),
    ],
    'anti_abuse' => [
        'enabled' => env('ANTI_ABUSE_ENABLED', ! $isLocalLike),
        'honeypot_field' => env('UPLOAD_HONEYPOT_FIELD', 'website'),
        'minimum_form_fill_seconds' => env('UPLOAD_MIN_FORM_FILL_SECONDS', 2),
        'maximum_form_age_seconds' => env('UPLOAD_MAX_FORM_AGE_SECONDS', 86400),
        'scoring' => [
            'block_threshold' => env('ANTI_ABUSE_BLOCK_THRESHOLD', 100),
            'warning_threshold' => env('ANTI_ABUSE_WARNING_THRESHOLD', 60),
            'score_ttl_seconds' => env('ANTI_ABUSE_SCORE_TTL_SECONDS', 86400),
            'request_rate_window_seconds' => env('ANTI_ABUSE_REQUEST_RATE_WINDOW_SECONDS', 60),
            'request_rate_threshold' => env('ANTI_ABUSE_REQUEST_RATE_THRESHOLD', 120),
            'repeated_action_window_seconds' => env('ANTI_ABUSE_REPEATED_ACTION_WINDOW_SECONDS', 300),
            'repeated_action_threshold' => env('ANTI_ABUSE_REPEATED_ACTION_THRESHOLD', 25),
            'suspicious_user_agent_penalty' => env('ANTI_ABUSE_SUSPICIOUS_UA_PENALTY', 30),
            'high_rate_penalty' => env('ANTI_ABUSE_HIGH_RATE_PENALTY', 20),
            'repeated_action_penalty' => env('ANTI_ABUSE_REPEATED_ACTION_PENALTY', 20),
            'prior_blocks_penalty' => env('ANTI_ABUSE_PRIOR_BLOCKS_PENALTY', 10),
            'decay_on_success' => env('ANTI_ABUSE_DECAY_ON_SUCCESS', 15),
            'suspicious_user_agents' => [
                'curl',
                'wget',
                'python-requests',
                'aiohttp',
                'scrapy',
                'sqlmap',
                'nikto',
                'nmap',
                'masscan',
                'zgrab',
                'go-http-client',
                'headlesschrome',
                'phantomjs',
            ],
        ],
        'upload_throttling' => [
            'enabled' => env('ANTI_ABUSE_UPLOAD_THROTTLING_ENABLED', ! $isLocalLike),
            'ip_uploads_per_minute' => env('ANTI_ABUSE_IP_UPLOADS_PER_MINUTE', 10),
            'visitor_uploads_per_hour' => env('ANTI_ABUSE_VISITOR_UPLOADS_PER_HOUR', env('ANTI_ABUSE_USER_UPLOADS_PER_HOUR', 40)),
            'user_uploads_per_hour' => env('ANTI_ABUSE_USER_UPLOADS_PER_HOUR', 40),
            'penalty_points' => env('ANTI_ABUSE_UPLOAD_RATE_PENALTY_POINTS', 10),
        ],
        'queue_guard' => [
            'enabled' => env('ANTI_ABUSE_QUEUE_GUARD_ENABLED', ! $isLocalLike),
            'analysis_queue_max_depth' => env('ANTI_ABUSE_ANALYSIS_QUEUE_MAX_DEPTH', 500),
            'penalty_points' => env('ANTI_ABUSE_QUEUE_GUARD_PENALTY_POINTS', 15),
        ],
        'progressive_trust' => [
            'enabled' => env('ANTI_ABUSE_PROGRESSIVE_TRUST_ENABLED', true),
            'trusted_after_successful_uploads' => env('ANTI_ABUSE_TRUSTED_AFTER_SUCCESSFUL_UPLOADS', 5),
            'trusted_max_score' => env('ANTI_ABUSE_TRUSTED_MAX_SCORE', 40),
            'success_window_seconds' => env('ANTI_ABUSE_SUCCESS_WINDOW_SECONDS', 2592000),
            'captcha_required_for_new_visitors' => env(
                'ANTI_ABUSE_CAPTCHA_REQUIRED_FOR_NEW_VISITORS',
                env('ANTI_ABUSE_CAPTCHA_REQUIRED_FOR_NEW_USERS', false)
            ),
            'captcha_required_for_new_users' => env('ANTI_ABUSE_CAPTCHA_REQUIRED_FOR_NEW_USERS', false),
            'apply_to_guests' => env('ANTI_ABUSE_CAPTCHA_APPLY_TO_GUESTS', false),
            'captcha_penalty_points' => env('ANTI_ABUSE_CAPTCHA_PENALTY_POINTS', 10),
        ],
        'captcha' => [
            'enabled' => env('ANTI_ABUSE_CAPTCHA_ENABLED', false),
            'provider' => env('ANTI_ABUSE_CAPTCHA_PROVIDER', 'turnstile'),
            'field' => env('ANTI_ABUSE_CAPTCHA_FIELD', 'captcha_token'),
            'timeout_seconds' => env('ANTI_ABUSE_CAPTCHA_TIMEOUT_SECONDS', 5),
            'fail_open' => env('ANTI_ABUSE_CAPTCHA_FAIL_OPEN', false),
            'turnstile' => [
                'site_key' => env('TURNSTILE_SITE_KEY', ''),
                'secret' => env('TURNSTILE_SECRET_KEY', ''),
                'verify_url' => env('TURNSTILE_VERIFY_URL', 'https://challenges.cloudflare.com/turnstile/v0/siteverify'),
            ],
        ],
        'monitoring' => [
            'enabled' => env('ANTI_ABUSE_MONITORING_ENABLED', ! $isLocalLike),
            'window_minutes' => env('ANTI_ABUSE_MONITORING_WINDOW_MINUTES', 15),
            'alerting_enabled' => env('ANTI_ABUSE_ALERTING_ENABLED', false),
            'score_blocks_threshold' => env('ANTI_ABUSE_ALERT_SCORE_BLOCKS_THRESHOLD', 20),
            'queue_guard_hits_threshold' => env('ANTI_ABUSE_ALERT_QUEUE_GUARD_THRESHOLD', 5),
            'new_trust_ratio_threshold' => env('ANTI_ABUSE_ALERT_NEW_TRUST_RATIO_THRESHOLD', 0.9),
            'webhook_url' => env('ANTI_ABUSE_ALERT_WEBHOOK_URL', ''),
            'metrics_webhook_url' => env('ANTI_ABUSE_METRICS_WEBHOOK_URL', ''),
            'statsd' => [
                'enabled' => env('ANTI_ABUSE_METRICS_STATSD_ENABLED', false),
                'host' => env('ANTI_ABUSE_METRICS_STATSD_HOST', '127.0.0.1'),
                'port' => env('ANTI_ABUSE_METRICS_STATSD_PORT', 8125),
                'prefix' => env('ANTI_ABUSE_METRICS_STATSD_PREFIX', 'helpzaim.anti_abuse'),
            ],
        ],
    ],
    'upload_intake' => [
        'max_documents_per_request' => env('UPLOAD_MAX_DOCUMENTS_PER_REQUEST', 20),
        'magic_signature_check' => env('UPLOAD_MAGIC_SIGNATURE_CHECK', true),
        'clamav' => [
            'enabled' => env('CLAMAV_ENABLED', false),
            'binary' => env('CLAMAV_BINARY', 'clamscan'),
            'timeout_seconds' => env('CLAMAV_TIMEOUT_SECONDS', 20),
            'fail_open' => env('CLAMAV_FAIL_OPEN', true),
        ],
    ],
    'internal_api' => [
        'require_token_for_java_cases' => env('JAVA_CASES_REQUIRE_TOKEN', false),
        'token' => env('JAVA_CASES_INTERNAL_TOKEN', ''),
    ],
    'internal_services' => [
        'enabled' => env('INTERNAL_SERVICES_ENABLED', false),
        'token' => env('INTERNAL_SERVICES_TOKEN', ''),
        'allowed_ips' => env('INTERNAL_SERVICES_ALLOWED_IPS', ''),
    ],
    'split_architecture' => [
        'enabled' => env('SPLIT_ARCHITECTURE_ENABLED', false),
        'public_layer_name' => env('SPLIT_ARCH_PUBLIC_LAYER_NAME', 'laravel-public-api'),
        'internal_layer_name' => env('SPLIT_ARCH_INTERNAL_LAYER_NAME', 'internal-services'),
        'database_access' => env('SPLIT_ARCH_DATABASE_ACCESS', 'internal-only'),
    ],
    'headers' => [
        'x_frame_options' => env('SECURITY_HEADER_X_FRAME_OPTIONS', 'DENY'),
        'x_content_type_options' => env('SECURITY_HEADER_X_CONTENT_TYPE_OPTIONS', 'nosniff'),
        'referrer_policy' => env('SECURITY_HEADER_REFERRER_POLICY', 'strict-origin-when-cross-origin'),
        'permissions_policy' => env('SECURITY_HEADER_PERMISSIONS_POLICY', 'camera=(), microphone=(), geolocation=(), payment=()'),
        'cross_origin_opener_policy' => env('SECURITY_HEADER_COOP', 'same-origin'),
        'cross_origin_resource_policy' => env('SECURITY_HEADER_CORP', 'same-origin'),
        'content_security_policy' => env(
            'SECURITY_HEADER_CSP',
            "default-src 'self'; base-uri 'self'; form-action 'self'; frame-ancestors 'none'; object-src 'none'; script-src 'self' 'unsafe-inline'; style-src 'self' 'unsafe-inline'; img-src 'self' data: blob:; font-src 'self' data:; connect-src 'self'; upgrade-insecure-requests"
        ),
        'hsts' => [
            'enabled' => env('SECURITY_HEADER_HSTS_ENABLED', true),
            'max_age' => env('SECURITY_HEADER_HSTS_MAX_AGE', 31536000),
            'include_subdomains' => env('SECURITY_HEADER_HSTS_INCLUDE_SUBDOMAINS', true),
            'preload' => env('SECURITY_HEADER_HSTS_PRELOAD', false),
        ],
    ],
    'document_analysis' => [
        'driver' => $documentAnalysisDriver,
        'java_api' => [
            'enabled' => $documentAnalysisDriver === 'java_api',
            'healthcheck_enabled' => env('DOCUMENT_ANALYSIS_JAVA_HEALTHCHECK_ENABLED', true),
            'healthcheck_fail_closed' => env('DOCUMENT_ANALYSIS_JAVA_HEALTHCHECK_FAIL_CLOSED', true),
            'allow_php_fallback' => env('DOCUMENT_ANALYSIS_PHP_FALLBACK', false),
            'auto_start_local' => env('DOCUMENT_ANALYSIS_JAVA_AUTO_START_LOCAL', $isLocalLike),
            'auto_start_wait_seconds' => env('DOCUMENT_ANALYSIS_JAVA_AUTO_START_WAIT_SECONDS', 12),
            'auto_start_log' => env('DOCUMENT_ANALYSIS_JAVA_AUTO_START_LOG', '/tmp/helpzaim_java_bridge.log'),
            'cli_fallback_enabled' => env('DOCUMENT_ANALYSIS_JAVA_CLI_FALLBACK_ENABLED', $isLocalLike),
            'cli_runner' => env('DOCUMENT_ANALYSIS_JAVA_CLI_RUNNER', base_path('java-refund-service/bin/laravel_analyze.sh')),
            'cli_timeout_seconds' => env('DOCUMENT_ANALYSIS_JAVA_CLI_TIMEOUT_SECONDS', $isLocalLike ? 240 : 180),
            'extraction_cli_fallback_enabled' => env('DOCUMENT_ANALYSIS_JAVA_EXTRACTION_CLI_FALLBACK_ENABLED', $isLocalLike),
            'extraction_cli_runner' => env('DOCUMENT_ANALYSIS_JAVA_EXTRACTION_CLI_RUNNER', base_path('java-refund-service/bin/laravel_extract.sh')),
            'extraction_cli_timeout_seconds' => env('DOCUMENT_ANALYSIS_JAVA_EXTRACTION_CLI_TIMEOUT_SECONDS', $isLocalLike ? 180 : 120),
            'unavailable_message' => env(
                'DOCUMENT_ANALYSIS_JAVA_UNAVAILABLE_MESSAGE',
                'Сервис анализа временно недоступен. Повторите загрузку через несколько минут.'
            ),
        ],
        'java_bridge' => [
            'enabled' => $documentAnalysisDriver === 'java_bridge',
            'runner' => env('DOCUMENT_ANALYSIS_JAVA_RUNNER', base_path('java-refund-service/bin/laravel_extract.sh')),
            'timeout_seconds' => env('DOCUMENT_ANALYSIS_JAVA_TIMEOUT_SECONDS', $isLocalLike ? 180 : 120),
            'allow_php_fallback' => env('DOCUMENT_ANALYSIS_PHP_FALLBACK', false),
            'ocr_enabled' => env('HELPZAIM_OCR_ENABLED', true),
            'tessdata_prefix' => env('TESSDATA_PREFIX', '/opt/homebrew/share/tessdata'),
            'jna_library_path' => env('JNA_LIBRARY_PATH', '/opt/homebrew/lib:/usr/local/lib'),
        ],
        'fast_mode_local' => env('DOCUMENT_ANALYSIS_FAST_MODE_LOCAL', $isLocalLike),
        'pdf_text_try_pdftotext' => env('PDF_TEXT_TRY_PDFTOTEXT', true),
        'pdf_text_pdftotext_timeout_seconds' => env('PDF_TEXT_PDFTOTEXT_TIMEOUT_SECONDS', $isLocalLike ? 5 : 8),
        'pdf_text_pdftotext_max_pages' => env('PDF_TEXT_PDFTOTEXT_MAX_PAGES', 12),
        'pdf_text_stream_scan_max_bytes' => env('PDF_TEXT_STREAM_SCAN_MAX_BYTES', 6291456),
        'pdf_text_stream_scan_max_streams' => env('PDF_TEXT_STREAM_SCAN_MAX_STREAMS', 350),
        'pdf_text_max_single_stream_bytes' => env('PDF_TEXT_MAX_SINGLE_STREAM_BYTES', 2097152),
        'pdf_text_min_chars_for_ocr_stop' => env('PDF_TEXT_MIN_CHARS_FOR_OCR_STOP', $isLocalLike ? 1200 : 1800),
        'pdf_ocr_max_pages' => env('PDF_OCR_MAX_PAGES', 12),
        'pdf_ocr_min_pages_before_stop' => env('PDF_OCR_MIN_PAGES_BEFORE_STOP', $isLocalLike ? 8 : 8),
        'ocr_resample_width' => env('OCR_RESAMPLE_WIDTH', 2480),
        'pdf_render_scale' => env('PDF_RENDER_SCALE', 3),
        'pdf_render_timeout_seconds' => env('PDF_RENDER_TIMEOUT_SECONDS', $isLocalLike ? 45 : 45),
        'ocr_timeout_seconds' => env('OCR_TIMEOUT_SECONDS', $isLocalLike ? 20 : 20),
    ],
    'document_generation' => [
        'chrome_html_to_pdf_enabled' => env('DOCUMENT_GENERATION_CHROME_HTML_TO_PDF_ENABLED', false),
        'chrome_binary' => env('DOCUMENT_GENERATION_CHROME_BINARY', '/Applications/Google Chrome.app/Contents/MacOS/Google Chrome'),
        'chrome_timeout_seconds' => env('DOCUMENT_GENERATION_CHROME_TIMEOUT_SECONDS', $isLocalLike ? 90 : 60),
        'java_docx_attachments_enabled' => env('DOCUMENT_GENERATION_JAVA_DOCX_ATTACHMENTS_ENABLED', true),
        'java_docx_attachments_runner' => env('DOCUMENT_GENERATION_JAVA_DOCX_ATTACHMENTS_RUNNER', base_path('java-refund-service/bin/append_docx_attachments.sh')),
        'java_docx_attachments_timeout_seconds' => env('DOCUMENT_GENERATION_JAVA_DOCX_ATTACHMENTS_TIMEOUT_SECONDS', $isLocalLike ? 240 : 180),
        'java_docx_to_pdf_enabled' => env('DOCUMENT_GENERATION_JAVA_DOCX_TO_PDF_ENABLED', true),
        'java_docx_to_pdf_runner' => env('DOCUMENT_GENERATION_JAVA_DOCX_TO_PDF_RUNNER', base_path('java-refund-service/bin/docx_to_pdf.sh')),
        'java_docx_to_pdf_timeout_seconds' => env('DOCUMENT_GENERATION_JAVA_DOCX_TO_PDF_TIMEOUT_SECONDS', $isLocalLike ? 180 : 120),
    ],
];
