<?php

return [
    'catalog' => [
        'moneyman' => [
            'brand_label' => 'Moneyman',
            'default_template_strategy' => 'moneyman_health_bundle',
            'document_template' => \App\Services\DocumentTemplates\Brands\MoneymanBrandDocumentTemplate::class,
            'default_recipient' => [
                'type' => 'mfo',
                'directory_key' => 'mfo.moneyman',
            ],
            'services' => [
                [
                    'key' => 'online_doctor',
                    'service_directory_key' => 'online_doctor',
                    'label' => 'Онлайн доктор',
                    'category' => 'health_service',
                    'patterns' => ['онлайн доктор', 'онлайн-доктор'],
                    'template_strategy' => 'moneyman_health_bundle',
                    'recipient_type' => 'mfo',
                    'recipient_label' => 'ООО МФК «Мани Мен»',
                    'observed_amounts' => ['1 390 ₽'],
                    'demands' => [
                        'Прекратить предоставление сервиса «Онлайн доктор»',
                    ],
                    'legal_basis' => [
                        'Отказ от медицинского/информационного сервиса, подключённого вместе с займом',
                    ],
                    'attachments' => [
                        'Копия кредитного договора',
                    ],
                ],
                [
                    'key' => 'health_care_bundle',
                    'service_directory_key' => 'health_care_bundle',
                    'label' => 'Забота о здоровье',
                    'category' => 'health_service',
                    'patterns' => ['забота о здоровье'],
                    'template_strategy' => 'moneyman_health_bundle',
                    'recipient_type' => 'mfo',
                    'recipient_label' => 'ООО МФК «Мани Мен»',
                    'observed_amounts' => ['4 990 ₽'],
                    'demands' => [
                        'Прекратить предоставление пакета «Забота о здоровье»',
                    ],
                    'legal_basis' => [
                        'Отказ от пакета услуг, связанного с медицинской поддержкой',
                    ],
                    'attachments' => [
                        'Копия кредитного договора',
                    ],
                ],
            ],
        ],
        'bistrodengi' => [
            'brand_label' => 'Быстроденьги',
            'default_template_strategy' => 'score_service_refund',
            'document_template' => \App\Services\DocumentTemplates\Brands\BistrodengiBrandDocumentTemplate::class,
            'default_recipient' => [
                'type' => 'mfo',
                'directory_key' => 'mfo.bistrodengi',
            ],
            'services' => [
                [
                    'key' => 'eqscoreplus',
                    'service_directory_key' => 'eqscoreplus',
                    'label' => 'EQScorePlus',
                    'category' => 'score_service',
                    'patterns' => ['eqscoreplus'],
                    'template_strategy' => 'score_service_refund',
                    'recipient_type' => 'mfo',
                    'recipient_label' => 'ООО «Быстроденьги» МФК',
                    'observed_amounts' => ['1 100 ₽'],
                    'demands' => [
                        'Отключить сервис «EQScorePlus» и прекратить его дальнейшее предоставление',
                    ],
                    'legal_basis' => [
                        'Отказ от платного скорингового/рейтингового сервиса, не обязательного для выдачи займа',
                    ],
                    'attachments' => [
                        'Копия кредитного договора',
                    ],
                ],
            ],
        ],
        'smsfinance' => [
            'brand_label' => 'SMSFinance',
            'default_template_strategy' => 'ancillary_bundle_refund',
            'document_template' => \App\Services\DocumentTemplates\Brands\SmsFinanceBrandDocumentTemplate::class,
            'default_recipient' => [
                'type' => 'mfo',
                'directory_key' => 'mfo.smsfinance',
            ],
            'services' => [
                [
                    'key' => 'smsfinance_unitim',
                    'service_directory_key' => 'unitim',
                    'label' => 'Дополнительная услуга ООО «ЮНИТИМ»',
                    'category' => 'ancillary_bundle',
                    'patterns' => ['юнитим', 'юнитим 1779', 'ооо «юнитим»', 'ооо "юнитим"'],
                    'template_strategy' => 'ancillary_bundle_refund',
                    'recipient_type' => 'mfo',
                    'recipient_label' => 'ООО МКК «СМСФИНАНС»',
                    'observed_amounts' => ['1 779 ₽'],
                    'demands' => [
                        'Прекратить оказание дополнительной услуги ООО «ЮНИТИМ»',
                    ],
                    'legal_basis' => [
                        'Отказ от дополнительной услуги, оформленной одновременно с договором займа',
                    ],
                    'attachments' => [
                        'Копия кредитного договора',
                    ],
                    'delivery_channel' => 'Направьте заявление на E-mail: info@vivus.ru.',
                ],
                [
                    'key' => 'smsfinance_my_psychologist',
                    'service_directory_key' => 'my_psychologist',
                    'label' => 'Услуга по программе "Мой психолог"',
                    'category' => 'psych_service',
                    'patterns' => ['мой психолог'],
                    'template_strategy' => 'psych_service_refund',
                    'recipient_type' => 'mfo',
                    'recipient_label' => 'ООО МКК «СМСФИНАНС»',
                    'observed_amounts' => ['1 800 ₽'],
                    'demands' => [
                        'Прекратить предоставление сервиса «Мой психолог»',
                    ],
                    'legal_basis' => [
                        'Отказ от дополнительной услуги психологической поддержки, подключённой одновременно с займом',
                    ],
                    'attachments' => [
                        'Копия кредитного договора',
                    ],
                    'delivery_channel' => 'Направьте заявление на E-mail: info@vivus.ru.',
                ],
                [
                    'key' => 'smsfinance_my_doctor_online',
                    'service_directory_key' => 'my_doctor_online',
                    'label' => 'Услуга по программе "Мой доктор онлайн"',
                    'category' => 'health_service',
                    'patterns' => ['мой доктор онлайн'],
                    'template_strategy' => 'ancillary_bundle_refund',
                    'recipient_type' => 'mfo',
                    'recipient_label' => 'ООО МКК «СМСФИНАНС»',
                    'observed_amounts' => ['1 300 ₽'],
                    'demands' => [
                        'Прекратить предоставление сервиса «Мой доктор онлайн»',
                    ],
                    'legal_basis' => [
                        'Отказ от дополнительной дистанционной услуги, подключённой одновременно с займом',
                    ],
                    'attachments' => [
                        'Копия кредитного договора',
                    ],
                    'delivery_channel' => 'Направьте заявление на E-mail: info@vivus.ru.',
                ],
            ],
        ],
        'zaymonline' => [
            'brand_label' => 'Займ Онлайн',
            'default_template_strategy' => 'insurance_refund_30_days',
            'default_recipient' => [
                'type' => 'mfo',
                'directory_key' => 'mfo.zaymonline',
            ],
            'services' => [
                [
                    'key' => 'zaymonline_insurance',
                    'label' => 'Дополнительная страховая услуга',
                    'category' => 'insurance',
                    'patterns' => [
                        'добровольное оформление дополнительной услуги',
                        'генеральному договору страхования',
                        'стоимость страхования составляет',
                        'альфастрахование',
                    ],
                    'template_strategy' => 'insurance_refund_30_days',
                    'recipient_type' => 'mfo',
                    'recipient_label' => 'ООО МКК «Займ Онлайн»',
                    'recipient_directory_key' => 'mfo.zaymonline',
                    'observed_amounts' => ['1 200 ₽'],
                    'demands' => [
                        'Прекратить действие дополнительной страховой услуги, оформленной вместе с займом',
                    ],
                    'legal_basis' => [
                        'Отказ от страховой услуги, подключённой одновременно с заключением договора займа',
                    ],
                    'attachments' => [
                        'Копия договора займа',
                        'Копия заявления о подключении услуги',
                    ],
                ],
            ],
        ],
        'reizor' => [
            'brand_label' => 'Рейзор',
            'default_template_strategy' => 'ancillary_bundle_refund',
            'default_recipient' => [
                'type' => 'mfo',
                'directory_key' => 'mfo.reizor',
            ],
            'services' => [
                [
                    'key' => 'reizor_vitamed_access',
                    'service_directory_key' => 'cashmed',
                    'label' => 'Лицензионный ключ доступа к сервису cashmed.ru',
                    'category' => 'software_access',
                    'patterns' => [
                        'cashmed.ru',
                        'витамед',
                        'лицензионный ключ доступа к https://cashmed.ru',
                        'стоимость лицензионного ключа',
                    ],
                    'template_strategy' => 'ancillary_bundle_refund',
                    'recipient_type' => 'mfo',
                    'recipient_label' => 'ООО «Микрокредитная компания «Рейзор»',
                    'recipient_directory_key' => 'mfo.reizor',
                    'observed_amounts' => ['6 800 ₽'],
                    'demands' => [
                        'Прекратить предоставление сервиса по лицензионному ключу cashmed.ru',
                    ],
                    'legal_basis' => [
                        'Отказ от дополнительного цифрового сервиса, оформленного одновременно с займом',
                    ],
                    'attachments' => [
                        'Копия договора займа',
                        'Копия сертификата/ключа доступа',
                    ],
                ],
            ],
        ],
        'zaymigo' => [
            'brand_label' => 'Займиго',
            'default_template_strategy' => 'job_loss_bundle_refund',
            'document_template' => \App\Services\DocumentTemplates\Brands\ZaymigoBrandDocumentTemplate::class,
            'default_recipient' => [
                'type' => 'mfo',
                'directory_key' => 'mfo.zaymigo',
            ],
            'services' => [
                [
                    'key' => 'life_insurance',
                    'label' => 'Страхование жизни',
                    'category' => 'insurance',
                    'patterns' => ['страхование жизни'],
                    'template_strategy' => 'insurance_refund_30_days',
                    'recipient_type' => 'mfo',
                    'recipient_label' => 'ООО «Займиго МФК»',
                    'observed_amounts' => ['3 570 ₽'],
                    'demands' => [
                        'Исключить заявителя из числа застрахованных лиц по услуге «Страхование жизни»',
                    ],
                    'legal_basis' => [
                        'Отказ от договора личного страхования и требование возврата страховой премии',
                    ],
                    'attachments' => [
                        'Копия кредитного договора',
                    ],
                ],
                [
                    'key' => 'job_loss_protection',
                    'label' => 'Защита от потери работы',
                    'category' => 'insurance',
                    'patterns' => ['защита от потери работы'],
                    'template_strategy' => 'job_loss_bundle_refund',
                    'recipient_type' => 'mfo',
                    'recipient_label' => 'ООО «Займиго МФК»',
                    'observed_amounts' => ['1 000 ₽'],
                    'demands' => [
                        'Прекратить действие пакета «Защита от потери работы»',
                    ],
                    'legal_basis' => [
                        'Отказ от страхового/партнёрского пакета, связанного с риском потери работы',
                    ],
                    'attachments' => [
                        'Копия кредитного договора',
                    ],
                ],
            ],
        ],
        'beriberu' => [
            'brand_label' => 'Бериберу',
            'default_template_strategy' => 'ancillary_bundle_refund',
            'default_recipient' => [
                'type' => 'mfo',
                'label' => 'ООО МКК «Бериберу»',
                'channel' => 'Направьте заявление в МФО через e-mail, личный кабинет или официальный адрес для обращений',
            ],
            'services' => [
                [
                    'key' => 'beriberu_additional_bundle',
                    'label' => 'Дополнительные услуги',
                    'category' => 'ancillary_bundle',
                    'patterns' => ['дополнительные услуги стоимостью', 'дополнительные услуги стоимостью 3890'],
                    'template_strategy' => 'ancillary_bundle_refund',
                    'recipient_type' => 'mfo',
                    'recipient_label' => 'ООО МКК «Бериберу»',
                    'observed_amounts' => ['3 890 ₽'],
                    'demands' => [
                        'Прекратить оказание всех дополнительных услуг, оформленных вместе с займом',
                    ],
                    'legal_basis' => [
                        'Отказ от дополнительного платного пакета услуг, не являющегося обязательным для займа',
                    ],
                    'attachments' => [
                        'Копия кредитного договора',
                    ],
                ],
            ],
        ],
        'moneyday' => [
            'brand_label' => 'Moneyday',
            'default_template_strategy' => 'ancillary_bundle_refund',
            'default_recipient' => [
                'type' => 'mfo',
                'label' => 'ООО МКК «МАНИДЭЙ»',
                'channel' => 'Направьте заявление в МФО через e-mail, личный кабинет или официальный адрес для обращений',
            ],
            'services' => [
                [
                    'key' => 'unisafe_antitheft',
                    'label' => 'Антивор (Unisafe)',
                    'category' => 'ancillary_bundle',
                    'patterns' => ['антивор', 'unisafe'],
                    'template_strategy' => 'ancillary_bundle_refund',
                    'recipient_type' => 'mfo',
                    'recipient_label' => 'ООО МКК «МАНИДЭЙ»',
                    'observed_amounts' => ['2 700 ₽'],
                    'demands' => [
                        'Прекратить предоставление сервиса «Антивор» по сертификату Unisafe',
                    ],
                    'legal_basis' => [
                        'Отказ от дополнительного сервиса, оформленного одновременно с займом и не обязательного для его получения',
                    ],
                    'attachments' => [
                        'Копия кредитного договора',
                    ],
                ],
            ],
        ],
        'denezhnaya-krepost' => [
            'brand_label' => 'Денежная крепость',
            'default_template_strategy' => 'mixed_bundle_refund',
            'default_recipient' => [
                'type' => 'mfo',
                'label' => 'ООО «Денежная крепость»',
                'channel' => 'Направьте заявление в МФО через e-mail, личный кабинет или официальный адрес для обращений',
            ],
            'services' => [
                [
                    'key' => 'accident_insurance',
                    'label' => 'Страховка от несчастных случаев',
                    'category' => 'insurance',
                    'patterns' => ['страховка от несчастных случаев'],
                    'template_strategy' => 'mixed_bundle_refund',
                    'recipient_type' => 'mfo',
                    'recipient_label' => 'ООО «Денежная крепость»',
                    'observed_amounts' => ['500 ₽'],
                    'demands' => [
                        'Прекратить действие услуги «Страховка от несчастных случаев»',
                    ],
                    'legal_basis' => [
                        'Отказ от страхового продукта, оформленного как дополнительная услуга к займу',
                    ],
                    'attachments' => [
                        'Копия кредитного договора',
                    ],
                ],
                [
                    'key' => 'telemedicine_bronze',
                    'label' => 'Телемедицина (Bronze-1800)',
                    'category' => 'health_service',
                    'patterns' => ['телемедицина', 'bronze-1800'],
                    'template_strategy' => 'mixed_bundle_refund',
                    'recipient_type' => 'mfo',
                    'recipient_label' => 'ООО «Денежная крепость»',
                    'observed_amounts' => ['1 800 ₽'],
                    'demands' => [
                        'Прекратить предоставление тарифа «Телемедицина» Bronze-1800',
                    ],
                    'legal_basis' => [
                        'Отказ от телемедицинского сервиса, подключённого как дополнительная услуга',
                    ],
                    'attachments' => [
                        'Копия кредитного договора',
                    ],
                ],
                [
                    'key' => 'legal_consultation_service',
                    'label' => 'Юридическая консультация',
                    'category' => 'legal_service',
                    'patterns' => ['юридическая консультация'],
                    'template_strategy' => 'legal_consultation_refund',
                    'recipient_type' => 'mfo',
                    'recipient_label' => 'ООО «Денежная крепость»',
                    'observed_amounts' => ['500 ₽'],
                    'demands' => [
                        'Прекратить предоставление услуги «Юридическая консультация»',
                    ],
                    'legal_basis' => [
                        'Отказ от дополнительной услуги правового характера, не обязательной для займа',
                    ],
                    'attachments' => [
                        'Копия кредитного договора',
                    ],
                ],
            ],
        ],
        'triumvirat' => [
            'brand_label' => 'Триумвират',
            'default_template_strategy' => 'mixed_bundle_refund',
            'default_recipient' => [
                'type' => 'mfo',
                'directory_key' => 'mfo.triumvirat',
            ],
            'services' => [
                [
                    'key' => 'financial_risk_insurance',
                    'label' => 'Страхование финансовых рисков',
                    'category' => 'insurance',
                    'patterns' => ['страхование финансовых рисков'],
                    'template_strategy' => 'mixed_bundle_refund',
                    'recipient_type' => 'mfo',
                    'recipient_label' => 'ООО МКК «Триумвират»',
                    'observed_amounts' => ['8 000 ₽ (в составе пакета)'],
                    'demands' => [
                        'Прекратить действие услуги «Страхование финансовых рисков»',
                    ],
                    'legal_basis' => [
                        'Отказ от страхового продукта, включённого в комбинированный пакет дополнительных услуг',
                    ],
                    'attachments' => [
                        'Копия кредитного договора',
                        'Копия чека прихода денежных средств',
                        'Копия чека оплаты займа',
                    ],
                ],
                [
                    'key' => 'accident_insurance_triumvirat',
                    'label' => 'Страховка от несчастных случаев',
                    'category' => 'insurance',
                    'patterns' => ['страховка от несчастных случаев'],
                    'template_strategy' => 'mixed_bundle_refund',
                    'recipient_type' => 'mfo',
                    'recipient_label' => 'ООО МКК «Триумвират»',
                    'observed_amounts' => ['8 000 ₽ (в составе пакета)'],
                    'demands' => [
                        'Прекратить действие услуги «Страховка от несчастных случаев»',
                    ],
                    'legal_basis' => [
                        'Отказ от страхового продукта, включённого в комбинированный пакет дополнительных услуг',
                    ],
                    'attachments' => [
                        'Копия кредитного договора',
                    ],
                ],
                [
                    'key' => 'virtual_clinic',
                    'label' => 'Виртуальная Клиника',
                    'category' => 'health_service',
                    'patterns' => ['виртуальная клиника', 'забота от соседа', 'amulex', 'национальная юридическая служба'],
                    'template_strategy' => 'mixed_bundle_refund',
                    'recipient_type' => 'mfo',
                    'recipient_label' => 'ООО МКК «Триумвират»',
                    'recipient_directory_key' => 'mfo.triumvirat',
                    'observed_amounts' => ['8 000 ₽ (в составе пакета)'],
                    'demands' => [
                        'Прекратить предоставление сервиса «Виртуальная Клиника»',
                    ],
                    'legal_basis' => [
                        'Отказ от дополнительного сервиса дистанционной медицинской поддержки, оформленного вместе с займом',
                    ],
                    'attachments' => [
                        'Копия кредитного договора',
                    ],
                ],
            ],
        ],
        'centavr' => [
            'brand_label' => 'ЦЕНТАВР',
            'default_template_strategy' => 'software_access_refund',
            'document_template' => \App\Services\DocumentTemplates\Brands\CentavrBrandDocumentTemplate::class,
            'default_recipient' => [
                'type' => 'partner_service',
                'label' => 'Партнёрский сервис по лицензионному ключу',
                'channel' => 'Направьте заявление исполнителю конкретного цифрового сервиса (b-concierge.online или cashmed.ru) и продублируйте обращение в МФО.',
                'legal_address' => null,
                'requisites' => 'Лицензионный доступ к цифровому сервису',
            ],
            'services' => [
                [
                    'key' => 'b_concierge_access',
                    'service_directory_key' => 'b_concierge',
                    'label' => 'b-concierge.online',
                    'category' => 'software_access',
                    'patterns' => ['b-concierge.online', 'лицензионный ключ доступа к по для эвм'],
                    'template_strategy' => 'software_access_refund',
                    'recipient_type' => 'partner_service',
                    'recipient_directory_key' => 'partner.b_concierge',
                    'observed_amounts' => ['1 290 ₽'],
                    'demands' => [
                        'Аннулировать лицензионный ключ доступа к сервису b-concierge.online',
                    ],
                    'legal_basis' => [
                        'Отказ от платного лицензионного доступа к программному обеспечению, подключённого как дополнительная услуга',
                    ],
                    'attachments' => [
                        'Копия лицензионного ключа доступа',
                    ],
                ],
                [
                    'key' => 'cashmed_access',
                    'service_directory_key' => 'cashmed',
                    'label' => 'cashmed.ru',
                    'category' => 'software_access',
                    'patterns' => ['cashmed.ru', 'лицензионный ключ доступа к https://cashmed.ru'],
                    'template_strategy' => 'software_access_refund',
                    'recipient_type' => 'partner_service',
                    'recipient_directory_key' => 'partner.cashmed',
                    'observed_amounts' => ['9 200 ₽'],
                    'demands' => [
                        'Аннулировать лицензионный ключ доступа к сервису cashmed.ru',
                    ],
                    'legal_basis' => [
                        'Отказ от платного лицензионного доступа к программному обеспечению, подключённого как дополнительная услуга',
                    ],
                    'attachments' => [
                        'Копия лицензионного ключа доступа',
                    ],
                ],
            ],
        ],
        'veritas' => [
            'brand_label' => 'Веритас',
            'default_template_strategy' => 'software_access_refund',
            'document_template' => \App\Services\DocumentTemplates\Brands\VeritasBrandDocumentTemplate::class,
            'default_recipient' => [
                'type' => 'partner_service',
                'label' => 'Партнёрский сервис по лицензионному ключу',
                'channel' => 'Направьте заявление исполнителю конкретного цифрового сервиса (b-concierge.online или cashmed.ru) и продублируйте обращение в МФО.',
                'legal_address' => null,
                'requisites' => 'Лицензионный доступ к цифровому сервису',
            ],
            'services' => [
                [
                    'key' => 'b_concierge_access',
                    'service_directory_key' => 'b_concierge',
                    'label' => 'b-concierge.online',
                    'category' => 'software_access',
                    'patterns' => ['b-concierge.online'],
                    'template_strategy' => 'software_access_refund',
                    'recipient_type' => 'partner_service',
                    'recipient_directory_key' => 'partner.b_concierge',
                    'observed_amounts' => ['в составе пакета'],
                    'demands' => [
                        'Аннулировать лицензионный ключ доступа к сервису b-concierge.online',
                    ],
                    'legal_basis' => [
                        'Отказ от платного лицензионного доступа к программному обеспечению, подключённого как дополнительная услуга',
                    ],
                    'attachments' => [
                        'Копия лицензионного ключа доступа',
                    ],
                ],
                [
                    'key' => 'cashmed_access',
                    'service_directory_key' => 'cashmed',
                    'label' => 'cashmed.ru',
                    'category' => 'software_access',
                    'patterns' => ['cashmed.ru'],
                    'template_strategy' => 'software_access_refund',
                    'recipient_type' => 'partner_service',
                    'recipient_directory_key' => 'partner.cashmed',
                    'observed_amounts' => ['в составе пакета'],
                    'demands' => [
                        'Аннулировать лицензионный ключ доступа к сервису cashmed.ru',
                    ],
                    'legal_basis' => [
                        'Отказ от платного лицензионного доступа к программному обеспечению, подключённого как дополнительная услуга',
                    ],
                    'attachments' => [
                        'Копия лицензионного ключа доступа',
                    ],
                ],
            ],
        ],
        'kangariya' => [
            'brand_label' => 'МКК КАНГАРИЯ',
            'default_template_strategy' => 'software_access_refund',
            'default_recipient' => [
                'type' => 'partner_service',
                'label' => 'Исполнитель программного сервиса',
                'channel' => 'Направьте заявление исполнителю программного сервиса и продублируйте обращение в ООО МКК «КАНГАРИЯ».',
                'legal_address' => null,
                'requisites' => 'ООО МКК «КАНГАРИЯ»',
            ],
            'services' => [
                [
                    'key' => 'electronic_doctor',
                    'label' => 'Электронный доктор',
                    'category' => 'software_access',
                    'patterns' => ['электронный доктор'],
                    'template_strategy' => 'software_access_refund',
                    'recipient_type' => 'partner_service',
                    'recipient_label' => 'Исполнитель сервиса «Электронный доктор»',
                    'observed_amounts' => ['200 ₽'],
                    'demands' => [
                        'Прекратить предоставление доступа к ПО «Электронный доктор»',
                    ],
                    'legal_basis' => [
                        'Отказ от платного программного продукта, подключённого как дополнительная услуга',
                    ],
                    'attachments' => [
                        'Копия чека покупки дополнительных услуг',
                    ],
                ],
                [
                    'key' => 'stream24',
                    'label' => 'Стрим24',
                    'category' => 'software_access',
                    'patterns' => ['стрим24'],
                    'template_strategy' => 'software_access_refund',
                    'recipient_type' => 'partner_service',
                    'recipient_label' => 'Исполнитель сервиса «Стрим24»',
                    'observed_amounts' => ['1 100 ₽'],
                    'demands' => [
                        'Прекратить предоставление доступа к ПО «Стрим24»',
                    ],
                    'legal_basis' => [
                        'Отказ от платного программного продукта, подключённого как дополнительная услуга',
                    ],
                    'attachments' => [
                        'Копия чека покупки дополнительных услуг',
                    ],
                ],
                [
                    'key' => 'doclab',
                    'label' => 'Доклаб',
                    'category' => 'software_access',
                    'patterns' => ['доклаб'],
                    'template_strategy' => 'software_access_refund',
                    'recipient_type' => 'partner_service',
                    'recipient_label' => 'Исполнитель сервиса «Доклаб»',
                    'observed_amounts' => ['1 100 ₽'],
                    'demands' => [
                        'Прекратить предоставление доступа к ПО «Доклаб»',
                    ],
                    'legal_basis' => [
                        'Отказ от платного программного продукта, подключённого как дополнительная услуга',
                    ],
                    'attachments' => [
                        'Копия чека покупки дополнительных услуг',
                    ],
                ],
            ],
        ],
        'zaim-express' => [
            'brand_label' => 'Займ-Экспресс',
            'default_template_strategy' => 'legal_consultation_refund',
            'default_recipient' => [
                'type' => 'partner_service',
                'label' => 'Исполнитель услуги правовой консультации',
                'channel' => 'Направьте заявление исполнителю услуги правовой консультации и продублируйте обращение в ООО «Займ-Экспресс» МФК.',
                'legal_address' => null,
                'requisites' => 'ООО «Займ-Экспресс» МФК',
            ],
            'services' => [
                [
                    'key' => 'oral_legal_consultation',
                    'label' => 'Устная правовая консультация',
                    'category' => 'legal_service',
                    'patterns' => ['устная правовая консультация'],
                    'template_strategy' => 'legal_consultation_refund',
                    'recipient_type' => 'partner_service',
                    'recipient_label' => 'Исполнитель услуги правовой консультации',
                    'observed_amounts' => ['1 500 ₽'],
                    'demands' => [
                        'Прекратить предоставление услуги «Устная правовая консультация»',
                    ],
                    'legal_basis' => [
                        'Отказ от дополнительной услуги правового характера, не обязательной для займа',
                    ],
                    'attachments' => [
                        'Копия кредитного договора',
                    ],
                ],
            ],
        ],
        'dekada' => [
            'brand_label' => 'Декада',
            'default_template_strategy' => 'insurance_refund_30_days',
            'default_recipient' => [
                'type' => 'mfo',
                'label' => 'ООО МКК «Декада»',
                'channel' => 'Направьте заявление по официальным контактам ООО МКК «Декада».',
                'legal_address' => null,
                'requisites' => 'Рег. № 2403045010024',
            ],
            'services' => [
                [
                    'key' => 'dekada_collective_accident_insurance',
                    'label' => 'Добровольное коллективное страхование от несчастного случая',
                    'category' => 'insurance',
                    'patterns' => ['коллективного страхования от несчастного случая'],
                    'template_strategy' => 'insurance_refund_30_days',
                    'recipient_type' => 'mfo',
                    'recipient_label' => 'ООО МКК «Декада»',
                    'observed_amounts' => ['3 500 ₽'],
                    'demands' => [
                        'Исключить заявителя из программы добровольного коллективного страхования от несчастного случая',
                    ],
                    'legal_basis' => [
                        'Отказ от коллективного страхового продукта, подключённого одновременно с займом',
                    ],
                    'attachments' => [
                        'Копия кредитного договора',
                    ],
                    'delivery_channel' => 'Направьте заявление по официальным контактам ООО МКК «Декада».',
                ],
            ],
        ],
        'stabilnye-finansy' => [
            'brand_label' => 'Стабильные финансы',
            'default_template_strategy' => 'software_access_refund',
            'default_recipient' => [
                'type' => 'mfo',
                'label' => 'ООО МКК «Стабильные финансы»',
                'channel' => 'Направьте заявление по официальным контактам ООО МКК «Стабильные финансы» и приложите данные по продукту «Chargeback Лайт».',
                'legal_address' => null,
                'requisites' => 'ОГРН 1197746381876, ИНН 7704493556, рег. № 1903045009345',
            ],
            'services' => [
                [
                    'key' => 'chargeback_lite',
                    'service_directory_key' => 'chargeback_lite',
                    'label' => 'Chargeback Лайт',
                    'category' => 'software_access',
                    'patterns' => ['chargeback лайт'],
                    'template_strategy' => 'software_access_refund',
                    'recipient_type' => 'partner_service',
                    'recipient_label' => 'Исполнитель сервиса «Chargeback Лайт»',
                    'observed_amounts' => ['2 380 ₽'],
                    'demands' => [
                        'Прекратить предоставление доступа к сервису «Chargeback Лайт»',
                    ],
                    'legal_basis' => [
                        'Отказ от платного цифрового сервиса, подключённого как дополнительная услуга',
                    ],
                    'attachments' => [
                        'Копия кредитного договора',
                        'Подтверждение подключения «Chargeback Лайт»',
                    ],
                    'delivery_channel' => 'Направьте заявление исполнителю сервиса «Chargeback Лайт» и продублируйте в ООО МКК «Стабильные финансы».',
                ],
            ],
        ],
        'rus-fin' => [
            'brand_label' => 'РУС ФИН',
            'default_template_strategy' => 'ancillary_bundle_refund',
            'default_recipient' => [
                'type' => 'mfo',
                'label' => 'ООО МКК «РУС ФИН»',
                'channel' => 'Направьте заявление по официальным каналам ООО МКК «РУС ФИН»; если услуга связана с внешним эквайрингом, приложите чек.',
                'legal_address' => null,
                'requisites' => 'ООО МКК «РУС ФИН»',
            ],
            'services' => [
                [
                    'key' => 'kit_moscow_charge',
                    'label' => 'AO KIT MOSCOW RUS',
                    'category' => 'partner_service',
                    'patterns' => ['ao kit moscow rus', 'ао «кит»', 'ао кит'],
                    'template_strategy' => 'ancillary_bundle_refund',
                    'recipient_type' => 'mfo',
                    'recipient_label' => 'ООО МКК «РУС ФИН»',
                    'observed_amounts' => ['1 990 ₽'],
                    'demands' => [
                        'Вернуть денежные средства за дополнительную услугу, подтверждённую чеком AO KIT MOSCOW RUS',
                    ],
                    'legal_basis' => [
                        'Отказ от дополнительной услуги, оплата которой подтверждается отдельным чеком внешнего исполнителя',
                    ],
                    'attachments' => [
                        'Копия кредитного договора',
                        'Чек AO KIT MOSCOW RUS',
                    ],
                    'delivery_channel' => 'Направьте заявление в ООО МКК «РУС ФИН» с приложением чека AO KIT MOSCOW RUS.',
                ],
            ],
        ],
        'ztch' => [
            'brand_label' => 'ЗТЧ',
            'default_template_strategy' => 'insurance_refund_30_days',
            'default_recipient' => [
                'type' => 'mfo',
                'label' => 'ООО МКК «ЗТЧ»',
                'channel' => 'Направьте заявление по официальным контактам ООО МКК «ЗТЧ».',
                'legal_address' => null,
                'requisites' => 'Рег. № 2303336009996',
            ],
            'services' => [
                [
                    'key' => 'ztch_collective_accident_insurance',
                    'label' => 'Добровольное коллективное страхование от несчастного случая',
                    'category' => 'insurance',
                    'patterns' => ['коллективного страхования от несчастного случаястоимостью 3500'],
                    'template_strategy' => 'insurance_refund_30_days',
                    'recipient_type' => 'mfo',
                    'recipient_label' => 'ООО МКК «ЗТЧ»',
                    'observed_amounts' => ['3 500 ₽'],
                    'demands' => [
                        'Исключить заявителя из программы добровольного коллективного страхования от несчастного случая',
                    ],
                    'legal_basis' => [
                        'Отказ от коллективного страхового продукта, подключённого одновременно с займом',
                    ],
                    'attachments' => [
                        'Копия кредитного договора',
                    ],
                    'delivery_channel' => 'Направьте заявление по официальным контактам ООО МКК «ЗТЧ».',
                ],
            ],
        ],
        'vivus' => [
            'brand_label' => 'Vivus',
            'default_template_strategy' => 'ancillary_bundle_refund',
            'document_template' => \App\Services\DocumentTemplates\Brands\VivusBrandDocumentTemplate::class,
            'default_recipient' => [
                'type' => 'mfo',
                'directory_key' => 'mfo.vivus',
            ],
            'services' => [
                [
                    'key' => 'vivus_unitim',
                    'service_directory_key' => 'unitim',
                    'label' => 'Дополнительная услуга ООО «ЮНИТИМ»',
                    'category' => 'ancillary_bundle',
                    'patterns' => ['юнитим', 'юнитим 1779', 'ооо «юнитим»', 'ооо "юнитим"'],
                    'template_strategy' => 'ancillary_bundle_refund',
                    'recipient_type' => 'mfo',
                    'recipient_label' => 'ООО МКК «СМСФИНАНС»',
                    'observed_amounts' => ['1 779 ₽'],
                    'demands' => [
                        'Прекратить оказание дополнительной услуги ООО «ЮНИТИМ»',
                    ],
                    'legal_basis' => [
                        'Отказ от дополнительной услуги, оформленной одновременно с договором займа',
                    ],
                    'attachments' => [
                        'Копия кредитного договора',
                    ],
                    'delivery_channel' => 'Направьте заявление на E-mail: info@vivus.ru.',
                ],
                [
                    'key' => 'vivus_my_psychologist',
                    'service_directory_key' => 'my_psychologist',
                    'label' => 'Услуга по программе "Мой психолог"',
                    'category' => 'psych_service',
                    'patterns' => ['мой психолог'],
                    'template_strategy' => 'psych_service_refund',
                    'recipient_type' => 'mfo',
                    'recipient_label' => 'ООО МКК «СМСФИНАНС»',
                    'observed_amounts' => ['1 800 ₽'],
                    'demands' => [
                        'Прекратить предоставление сервиса «Мой психолог»',
                    ],
                    'legal_basis' => [
                        'Отказ от дополнительной услуги психологической поддержки, подключённой одновременно с займом',
                    ],
                    'attachments' => [
                        'Копия кредитного договора',
                    ],
                    'delivery_channel' => 'Направьте заявление на E-mail: info@vivus.ru.',
                ],
                [
                    'key' => 'vivus_my_doctor_online',
                    'service_directory_key' => 'my_doctor_online',
                    'label' => 'Услуга по программе "Мой доктор онлайн"',
                    'category' => 'health_service',
                    'patterns' => ['мой доктор онлайн'],
                    'template_strategy' => 'ancillary_bundle_refund',
                    'recipient_type' => 'mfo',
                    'recipient_label' => 'ООО МКК «СМСФИНАНС»',
                    'observed_amounts' => ['1 300 ₽'],
                    'demands' => [
                        'Прекратить предоставление сервиса «Мой доктор онлайн»',
                    ],
                    'legal_basis' => [
                        'Отказ от дополнительной дистанционной услуги, подключённой одновременно с займом',
                    ],
                    'attachments' => [
                        'Копия кредитного договора',
                    ],
                    'delivery_channel' => 'Направьте заявление на E-mail: info@vivus.ru.',
                ],
            ],
        ],
        'brokton' => [
            'brand_label' => 'БРОКТОН',
            'default_template_strategy' => 'ancillary_bundle_refund',
            'document_template' => \App\Services\DocumentTemplates\Brands\BroktonBrandDocumentTemplate::class,
            'default_recipient' => [
                'type' => 'partner_service',
                'directory_key' => 'partner.brokton',
            ],
            'services' => [
                [
                    'key' => 'brokton_partner_service',
                    'label' => 'Партнёрская услуга БРОКТОН',
                    'category' => 'partner_service',
                    'patterns' => ['броктон'],
                    'template_strategy' => 'ancillary_bundle_refund',
                    'recipient_type' => 'partner_service',
                    'recipient_directory_key' => 'partner.brokton',
                    'observed_amounts' => ['уточняется по документу'],
                    'demands' => [
                        'Прекратить оказание услуги, оформленной через ООО «БРОКТОН»',
                    ],
                    'legal_basis' => [
                        'Отказ от партнёрского сервиса, подключённого как дополнительная услуга',
                    ],
                    'attachments' => [
                        'Копия договора',
                    ],
                    'delivery_channel' => 'Направьте заявление непосредственно в ООО «БРОКТОН».',
                ],
            ],
        ],
        'kit' => [
            'brand_label' => 'АО «КИТ»',
            'default_template_strategy' => 'ancillary_bundle_refund',
            'document_template' => \App\Services\DocumentTemplates\Brands\KitBrandDocumentTemplate::class,
            'default_recipient' => [
                'type' => 'partner_service',
                'directory_key' => 'partner.ao_kit',
            ],
            'services' => [
                [
                    'key' => 'kit_partner_service',
                    'label' => 'Услуга АО «КИТ»',
                    'category' => 'partner_service',
                    'patterns' => ['ао «кит»', 'ао кит'],
                    'template_strategy' => 'ancillary_bundle_refund',
                    'recipient_type' => 'partner_service',
                    'recipient_directory_key' => 'partner.ao_kit',
                    'observed_amounts' => ['уточняется по документу'],
                    'demands' => [
                        'Прекратить оказание услуги, оформленной через АО «КИТ»',
                    ],
                    'legal_basis' => [
                        'Отказ от дополнительной услуги, оказываемой внешним партнёром',
                    ],
                    'attachments' => [
                        'Копия договора',
                    ],
                    'delivery_channel' => 'Направьте заявление непосредственно в АО «КИТ».',
                ],
            ],
        ],
        'luna' => [
            'brand_label' => 'МКК «Луна»',
            'default_template_strategy' => 'ancillary_bundle_refund',
            'document_template' => \App\Services\DocumentTemplates\Brands\LunaBrandDocumentTemplate::class,
            'default_recipient' => [
                'type' => 'mfo',
                'directory_key' => 'mfo.luna',
            ],
            'services' => [
                [
                    'key' => 'luna_service_refusal',
                    'label' => 'Услуга для клиентов ООО МКК «Луна»',
                    'category' => 'ancillary_bundle',
                    'patterns' => ['мкк «луна»', 'луна'],
                    'template_strategy' => 'ancillary_bundle_refund',
                    'recipient_type' => 'mfo',
                    'recipient_label' => 'ООО МКК «Луна»',
                    'observed_amounts' => ['уточняется по документу'],
                    'demands' => [
                        'Прекратить оказание подключённой дополнительной услуги для клиентов ООО МКК «Луна»',
                    ],
                    'legal_basis' => [
                        'Отказ от дополнительной услуги, не являющейся обязательной для займа',
                    ],
                    'attachments' => [
                        'Копия договора',
                    ],
                    'delivery_channel' => 'Направьте заявление по официальным каналам ООО МКК «Луна».',
                ],
            ],
        ],
        'kosmoviza' => [
            'brand_label' => 'Космовиза СФ',
            'default_template_strategy' => 'ancillary_bundle_refund',
            'default_recipient' => [
                'type' => 'partner_service',
                'label' => 'Космовиза СФ',
                'channel' => 'Направьте заявление непосредственно исполнителю услуги «Космовиза СФ» и продублируйте в МФО.',
                'legal_address' => null,
                'requisites' => 'Космовиза СФ',
            ],
            'services' => [
                [
                    'key' => 'kosmoviza_service',
                    'label' => 'Космовиза СФ',
                    'category' => 'partner_service',
                    'patterns' => ['космовиза сф'],
                    'template_strategy' => 'ancillary_bundle_refund',
                    'recipient_type' => 'partner_service',
                    'recipient_label' => 'Космовиза СФ',
                    'observed_amounts' => ['уточняется по документу'],
                    'demands' => [
                        'Прекратить оказание услуги «Космовиза СФ»',
                    ],
                    'legal_basis' => [
                        'Отказ от партнёрского сервиса, подключённого как дополнительная услуга',
                    ],
                    'attachments' => [
                        'Копия договора',
                    ],
                    'delivery_channel' => 'Направьте заявление непосредственно исполнителю услуги «Космовиза СФ».',
                ],
            ],
        ],
        'webzaim' => [
            'brand_label' => 'Web-zaim',
            'default_template_strategy' => 'ancillary_bundle_refund',
            'document_template' => \App\Services\DocumentTemplates\Brands\WebzaimBrandDocumentTemplate::class,
            'default_recipient' => [
                'type' => 'mfo',
                'directory_key' => 'mfo.webzaim',
            ],
            'services' => [
                [
                    'key' => 'webzaim_additional_service',
                    'label' => 'Дополнительная услуга, оформленная через сайт Web-zaim',
                    'category' => 'ancillary_bundle',
                    'patterns' => ['web-zaim', 'академическая web-zaim'],
                    'template_strategy' => 'ancillary_bundle_refund',
                    'recipient_type' => 'mfo',
                    'recipient_label' => 'ООО МКК «Академическая»',
                    'observed_amounts' => ['уточняется по документу'],
                    'demands' => [
                        'Прекратить оказание дополнительной услуги, оформленной через сайт Web-zaim, и вернуть удержанные денежные средства',
                    ],
                    'legal_basis' => [
                        'Сайт Web-zaim используется как канал оформления, а юридическим адресатом претензии является ООО МКК «Академическая»',
                        'Отказ от дополнительной услуги, не являющейся обязательной для займа',
                    ],
                    'attachments' => [
                        'Копия договора',
                    ],
                    'delivery_channel' => 'Направьте заявление через форму обращения или личный кабинет web-zaim.ru; продублируйте на info@web-zaim.ru.',
                ],
            ],
        ],
        'ykky' => [
            'brand_label' => 'ykky.ru',
            'default_template_strategy' => 'ancillary_bundle_refund',
            'default_recipient' => [
                'type' => 'mfo',
                'label' => 'ООО МКК «Стратосфера»',
                'directory_key' => 'mfo.stratosfera',
                'channel' => 'Направьте заявление кредитору ООО МКК «Стратосфера» через официальный e-mail или личный кабинет.',
                'legal_address' => null,
                'requisites' => 'ykky.ru / Стратосфера',
            ],
            'services' => [
                [
                    'key' => 'ykky_service',
                    'label' => 'Сервис ykky.ru',
                    'category' => 'partner_service',
                    'patterns' => ['ykky.ru', 'стратосфера ykky'],
                    'template_strategy' => 'ancillary_bundle_refund',
                    'recipient_type' => 'mfo',
                    'recipient_label' => 'ООО МКК «Стратосфера»',
                    'recipient_directory_key' => 'mfo.stratosfera',
                    'observed_amounts' => ['уточняется по документу'],
                    'demands' => [
                        'Прекратить оказание услуги, оформленной через сервис ykky.ru',
                    ],
                    'legal_basis' => [
                        'Отказ от дополнительной услуги цифрового сервиса, не обязательной для займа',
                    ],
                    'attachments' => [
                        'Копия договора',
                    ],
                    'delivery_channel' => 'Направьте заявление в ООО МКК «Стратосфера» и приложите страницу договора с подключением сервиса ykky.ru.',
                ],
            ],
        ],
        'payps' => [
            'brand_label' => 'Pay P.S.',
            'default_template_strategy' => 'ancillary_bundle_refund',
            'default_recipient' => [
                'type' => 'mfo',
                'label' => 'Pay P.S.',
                'channel' => 'Направьте заявление через форму обращения или личный кабинет payps.ru.',
                'legal_address' => null,
                'requisites' => 'payps.ru',
            ],
            'services' => [
                [
                    'key' => 'payps_additional_service',
                    'label' => 'Дополнительная услуга Pay P.S.',
                    'category' => 'ancillary_bundle',
                    'patterns' => ['pay p.s.', 'дополнительная услуга pay p.s.', 'сервис pay p.s.'],
                    'template_strategy' => 'ancillary_bundle_refund',
                    'recipient_type' => 'mfo',
                    'recipient_label' => 'Pay P.S.',
                    'observed_amounts' => ['уточняется по документу'],
                    'demands' => [
                        'Прекратить оказание дополнительной услуги, оформленной при подаче заявки через Pay P.S.',
                    ],
                    'legal_basis' => [
                        'Отказ от дополнительной услуги, подключённой при оформлении займа и не являющейся обязательной для получения кредита',
                    ],
                    'attachments' => [
                        'Копия договора займа',
                    ],
                    'delivery_channel' => 'Направьте заявление через форму обращения или личный кабинет payps.ru.',
                ],
            ],
        ],
        'webbankir' => [
            'brand_label' => 'Webbankir',
            'default_template_strategy' => 'ancillary_bundle_refund',
            'default_recipient' => [
                'type' => 'mfo',
                'label' => 'ООО МФК «ВЭББАНКИР»',
                'channel' => 'Направьте заявление через личный кабинет или форму обращения на webbankir.com.',
                'legal_address' => null,
                'requisites' => 'webbankir.com',
            ],
            'services' => [
                [
                    'key' => 'webbankir_additional_service',
                    'label' => 'Дополнительная услуга Webbankir',
                    'category' => 'ancillary_bundle',
                    'patterns' => ['webbankir.com', 'webbankir'],
                    'template_strategy' => 'ancillary_bundle_refund',
                    'recipient_type' => 'mfo',
                    'recipient_label' => 'ООО МФК «ВЭББАНКИР»',
                    'observed_amounts' => ['уточняется по документу'],
                    'demands' => [
                        'Прекратить оказание дополнительной услуги, подключённой при оформлении займа через Webbankir',
                    ],
                    'legal_basis' => [
                        'Отказ от дополнительной услуги, навязанной при дистанционном оформлении микрозайма',
                    ],
                    'attachments' => [
                        'Копия договора займа',
                    ],
                    'delivery_channel' => 'Направьте заявление через личный кабинет или форму обращения на webbankir.com.',
                ],
            ],
        ],
        'credit7' => [
            'brand_label' => 'Credit7',
            'default_template_strategy' => 'ancillary_bundle_refund',
            'default_recipient' => [
                'type' => 'mfo',
                'label' => 'Credit7',
                'channel' => 'Направьте заявление через официальный личный кабинет или форму обращения Credit7.',
                'legal_address' => null,
                'requisites' => 'credit7.ru',
            ],
            'services' => [
                [
                    'key' => 'credit7_service_package',
                    'label' => 'Пакет дополнительных услуг Credit7',
                    'category' => 'ancillary_bundle',
                    'patterns' => ['credit7.ru', 'credit7'],
                    'template_strategy' => 'ancillary_bundle_refund',
                    'recipient_type' => 'mfo',
                    'recipient_label' => 'Credit7',
                    'observed_amounts' => ['уточняется по документу'],
                    'demands' => [
                        'Прекратить оказание пакета дополнительных услуг, оформленного через Credit7',
                    ],
                    'legal_basis' => [
                        'Отказ от дополнительного пакета услуг, не обязательного для получения займа',
                    ],
                    'attachments' => [
                        'Копия договора займа',
                    ],
                    'delivery_channel' => 'Направьте заявление через официальный личный кабинет или форму обращения Credit7.',
                ],
            ],
        ],
        'ekapusta' => [
            'brand_label' => 'eKapusta',
            'default_template_strategy' => 'ancillary_bundle_refund',
            'default_recipient' => [
                'type' => 'mfo',
                'label' => 'eKapusta',
                'channel' => 'Направьте заявление через официальный личный кабинет eKapusta или форму поддержки.',
                'legal_address' => null,
                'requisites' => 'ekapusta.ru',
            ],
            'services' => [
                [
                    'key' => 'ekapusta_additional_service',
                    'label' => 'Дополнительная услуга eKapusta',
                    'category' => 'ancillary_bundle',
                    'patterns' => ['ekapusta.ru', 'екапуста'],
                    'template_strategy' => 'ancillary_bundle_refund',
                    'recipient_type' => 'mfo',
                    'recipient_label' => 'eKapusta',
                    'observed_amounts' => ['уточняется по документу'],
                    'demands' => [
                        'Прекратить оказание дополнительной услуги, подключённой в рамках займа eKapusta',
                    ],
                    'legal_basis' => [
                        'Отказ от платной дополнительной услуги, подключённой вместе с займом и не являющейся его обязательным условием',
                    ],
                    'attachments' => [
                        'Копия договора займа',
                    ],
                    'delivery_channel' => 'Направьте заявление через официальный личный кабинет eKapusta или форму поддержки.',
                ],
            ],
        ],
        'zaymer' => [
            'brand_label' => 'Займер',
            'default_template_strategy' => 'ancillary_bundle_refund',
            'default_recipient' => [
                'type' => 'mfo',
                'label' => 'ООО МФК «Займер»',
                'channel' => 'Направьте заявление через личный кабинет или форму поддержки Займер.',
                'legal_address' => null,
                'requisites' => 'zaymer.ru',
            ],
            'services' => [
                [
                    'key' => 'zaymer_additional_service',
                    'label' => 'Дополнительная услуга Займер',
                    'category' => 'ancillary_bundle',
                    'patterns' => ['zaymer.ru', 'займер'],
                    'template_strategy' => 'ancillary_bundle_refund',
                    'recipient_type' => 'mfo',
                    'recipient_label' => 'ООО МФК «Займер»',
                    'observed_amounts' => ['уточняется по документу'],
                    'demands' => [
                        'Прекратить оказание дополнительной услуги, подключённой при оформлении займа в Займер',
                    ],
                    'legal_basis' => [
                        'Отказ от навязанной дополнительной услуги, оформленной одновременно с договором займа',
                    ],
                    'attachments' => [
                        'Копия договора займа',
                    ],
                    'delivery_channel' => 'Направьте заявление через личный кабинет или форму поддержки Займер.',
                ],
            ],
        ],
        'turbozaim' => [
            'brand_label' => 'Turbozaim',
            'default_template_strategy' => 'ancillary_bundle_refund',
            'default_recipient' => [
                'type' => 'mfo',
                'label' => 'Turbozaim',
                'channel' => 'Направьте заявление через официальный канал поддержки Turbozaim.',
                'legal_address' => null,
                'requisites' => 'turbozaim.ru',
            ],
            'services' => [
                [
                    'key' => 'turbozaim_service_package',
                    'label' => 'Пакет дополнительных услуг Turbozaim',
                    'category' => 'ancillary_bundle',
                    'patterns' => ['turbozaim.ru', 'turbozaim'],
                    'template_strategy' => 'ancillary_bundle_refund',
                    'recipient_type' => 'mfo',
                    'recipient_label' => 'Turbozaim',
                    'observed_amounts' => ['уточняется по документу'],
                    'demands' => [
                        'Прекратить оказание пакета дополнительных услуг, оформленного через Turbozaim',
                    ],
                    'legal_basis' => [
                        'Отказ от дополнительного сервиса, предложенного вместе с займом и не обязательного для его получения',
                    ],
                    'attachments' => [
                        'Копия договора займа',
                    ],
                    'delivery_channel' => 'Направьте заявление через официальный канал поддержки Turbozaim.',
                ],
            ],
        ],
        'belkacredit' => [
            'brand_label' => 'BelkaCredit',
            'default_template_strategy' => 'ancillary_bundle_refund',
            'default_recipient' => [
                'type' => 'mfo',
                'label' => 'BelkaCredit',
                'channel' => 'Направьте заявление через личный кабинет или форму обращения BelkaCredit.',
                'legal_address' => null,
                'requisites' => 'belkacredit.ru',
            ],
            'services' => [
                [
                    'key' => 'belkacredit_additional_service',
                    'label' => 'Дополнительная услуга BelkaCredit',
                    'category' => 'ancillary_bundle',
                    'patterns' => ['belkacredit.ru', 'belkacredit'],
                    'template_strategy' => 'ancillary_bundle_refund',
                    'recipient_type' => 'mfo',
                    'recipient_label' => 'BelkaCredit',
                    'observed_amounts' => ['уточняется по документу'],
                    'demands' => [
                        'Прекратить оказание дополнительной услуги, оформленной в интерфейсе BelkaCredit',
                    ],
                    'legal_basis' => [
                        'Отказ от дополнительной платной услуги, подключённой при оформлении займа дистанционным способом',
                    ],
                    'attachments' => [
                        'Копия договора займа',
                    ],
                    'delivery_channel' => 'Направьте заявление через личный кабинет или форму обращения BelkaCredit.',
                ],
            ],
        ],
        'platiza' => [
            'brand_label' => 'Platiza',
            'default_template_strategy' => 'ancillary_bundle_refund',
            'default_recipient' => [
                'type' => 'mfo',
                'label' => 'Platiza',
                'channel' => 'Направьте заявление через официальный канал поддержки или личный кабинет Platiza.',
                'legal_address' => null,
                'requisites' => 'platiza.ru',
            ],
            'services' => [
                [
                    'key' => 'platiza_additional_service',
                    'label' => 'Дополнительная услуга Platiza',
                    'category' => 'ancillary_bundle',
                    'patterns' => ['platiza.ru', 'platiza'],
                    'template_strategy' => 'ancillary_bundle_refund',
                    'recipient_type' => 'mfo',
                    'recipient_label' => 'Platiza',
                    'observed_amounts' => ['уточняется по документу'],
                    'demands' => [
                        'Прекратить оказание дополнительной услуги, оформленной через Platiza',
                    ],
                    'legal_basis' => [
                        'Отказ от дополнительной услуги, подключённой вместе с микрозаймом и не являющейся обязательной для его выдачи',
                    ],
                    'attachments' => [
                        'Копия договора займа',
                    ],
                    'delivery_channel' => 'Направьте заявление через официальный канал поддержки или личный кабинет Platiza.',
                ],
            ],
        ],
    ],
];
