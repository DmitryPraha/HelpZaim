<?php

namespace App\Services;

use App\Models\ContentPageLayout;
use Illuminate\Support\Facades\Schema;

class PageLayoutService
{
    /**
     * @var array<string, string>
     */
    private const WIDTH_OPTIONS = [
        'narrow' => 'Узкий',
        'regular' => 'Обычный',
        'wide' => 'Широкий',
        'full' => 'На всю ширину',
    ];

    /**
     * @var array<string, string>
     */
    private const SPACING_OPTIONS = [
        'sm' => 'Компактный',
        'md' => 'Стандартный',
        'lg' => 'Свободный',
        'xl' => 'Воздушный',
    ];

    /**
     * @var array<string, string>
     */
    private const TITLE_SIZE_OPTIONS = [
        'sm' => 'Маленький',
        'md' => 'Средний',
        'lg' => 'Крупный',
        'xl' => 'Очень крупный',
    ];

    /**
     * @var array<string, string>
     */
    private const SURFACE_OPTIONS = [
        'plain' => 'Чистый фон',
        'card' => 'Белая карточка',
        'glass' => 'Стеклянная карточка',
        'accent' => 'С акцентным фоном',
    ];

    /**
     * @var array<string, string>
     */
    private const ALIGN_OPTIONS = [
        'left' => 'По левому краю',
        'center' => 'По центру',
    ];

    /**
     * @var array<string, string>
     */
    private const BUTTON_VARIANT_OPTIONS = [
        'primary' => 'Primary',
        'secondary' => 'Secondary',
        'ghost' => 'Ghost',
    ];

    /**
     * @var array<string, array<string, string>>
     */
    private const BLOCK_VISUAL_DEFAULTS = [
        'hero' => [
            'width' => 'wide',
            'spacing' => 'lg',
            'title_size' => 'xl',
            'surface' => 'glass',
            'align' => 'left',
            'button_variant' => 'primary',
        ],
        'topic_hubs' => [
            'width' => 'wide',
            'spacing' => 'md',
            'title_size' => 'lg',
            'surface' => 'card',
            'align' => 'left',
            'button_variant' => 'secondary',
        ],
        'cluster_hubs' => [
            'width' => 'wide',
            'spacing' => 'md',
            'title_size' => 'lg',
            'surface' => 'plain',
            'align' => 'left',
            'button_variant' => 'secondary',
        ],
        'featured_articles' => [
            'width' => 'wide',
            'spacing' => 'md',
            'title_size' => 'lg',
            'surface' => 'card',
            'align' => 'left',
            'button_variant' => 'secondary',
        ],
        'article_list' => [
            'width' => 'wide',
            'spacing' => 'md',
            'title_size' => 'lg',
            'surface' => 'plain',
            'align' => 'left',
            'button_variant' => 'secondary',
        ],
        'cases_hero' => [
            'width' => 'wide',
            'spacing' => 'lg',
            'title_size' => 'xl',
            'surface' => 'glass',
            'align' => 'center',
            'button_variant' => 'primary',
        ],
        'cases_featured' => [
            'width' => 'wide',
            'spacing' => 'md',
            'title_size' => 'lg',
            'surface' => 'plain',
            'align' => 'left',
            'button_variant' => 'secondary',
        ],
        'cases_benefits' => [
            'width' => 'wide',
            'spacing' => 'md',
            'title_size' => 'lg',
            'surface' => 'card',
            'align' => 'left',
            'button_variant' => 'secondary',
        ],
        'cases_catalog' => [
            'width' => 'wide',
            'spacing' => 'md',
            'title_size' => 'lg',
            'surface' => 'plain',
            'align' => 'left',
            'button_variant' => 'secondary',
        ],
        'cases_process' => [
            'width' => 'wide',
            'spacing' => 'md',
            'title_size' => 'lg',
            'surface' => 'card',
            'align' => 'left',
            'button_variant' => 'secondary',
        ],
        'cases_articles' => [
            'width' => 'wide',
            'spacing' => 'md',
            'title_size' => 'lg',
            'surface' => 'plain',
            'align' => 'left',
            'button_variant' => 'secondary',
        ],
        'cases_final' => [
            'width' => 'regular',
            'spacing' => 'lg',
            'title_size' => 'lg',
            'surface' => 'accent',
            'align' => 'left',
            'button_variant' => 'primary',
        ],
        'check_hero' => [
            'width' => 'wide',
            'spacing' => 'lg',
            'title_size' => 'xl',
            'surface' => 'glass',
            'align' => 'center',
            'button_variant' => 'primary',
        ],
        'check_benefits' => [
            'width' => 'wide',
            'spacing' => 'md',
            'title_size' => 'lg',
            'surface' => 'card',
            'align' => 'left',
            'button_variant' => 'secondary',
        ],
        'check_sources' => [
            'width' => 'wide',
            'spacing' => 'md',
            'title_size' => 'lg',
            'surface' => 'plain',
            'align' => 'left',
            'button_variant' => 'secondary',
        ],
        'check_final' => [
            'width' => 'regular',
            'spacing' => 'lg',
            'title_size' => 'lg',
            'surface' => 'accent',
            'align' => 'left',
            'button_variant' => 'primary',
        ],
        'home_hero' => [
            'width' => 'wide',
            'spacing' => 'lg',
            'title_size' => 'xl',
            'surface' => 'glass',
            'align' => 'center',
            'button_variant' => 'primary',
        ],
        'home_benefits' => [
            'width' => 'wide',
            'spacing' => 'md',
            'title_size' => 'lg',
            'surface' => 'card',
            'align' => 'left',
            'button_variant' => 'secondary',
        ],
        'home_cases' => [
            'width' => 'wide',
            'spacing' => 'md',
            'title_size' => 'lg',
            'surface' => 'plain',
            'align' => 'left',
            'button_variant' => 'secondary',
        ],
        'home_process' => [
            'width' => 'wide',
            'spacing' => 'md',
            'title_size' => 'lg',
            'surface' => 'card',
            'align' => 'left',
            'button_variant' => 'secondary',
        ],
        'home_articles' => [
            'width' => 'wide',
            'spacing' => 'md',
            'title_size' => 'lg',
            'surface' => 'plain',
            'align' => 'left',
            'button_variant' => 'secondary',
        ],
        'home_final' => [
            'width' => 'regular',
            'spacing' => 'lg',
            'title_size' => 'lg',
            'surface' => 'accent',
            'align' => 'left',
            'button_variant' => 'primary',
        ],
        'faq_hero' => [
            'width' => 'wide',
            'spacing' => 'lg',
            'title_size' => 'xl',
            'surface' => 'glass',
            'align' => 'left',
            'button_variant' => 'primary',
        ],
        'faq_topics' => [
            'width' => 'regular',
            'spacing' => 'md',
            'title_size' => 'lg',
            'surface' => 'plain',
            'align' => 'left',
            'button_variant' => 'secondary',
        ],
        'faq_items' => [
            'width' => 'regular',
            'spacing' => 'md',
            'title_size' => 'lg',
            'surface' => 'card',
            'align' => 'left',
            'button_variant' => 'secondary',
        ],
        'faq_analysis' => [
            'width' => 'regular',
            'spacing' => 'md',
            'title_size' => 'lg',
            'surface' => 'plain',
            'align' => 'left',
            'button_variant' => 'secondary',
        ],
        'faq_final' => [
            'width' => 'regular',
            'spacing' => 'lg',
            'title_size' => 'lg',
            'surface' => 'accent',
            'align' => 'left',
            'button_variant' => 'primary',
        ],
        'contact_hero' => [
            'width' => 'wide',
            'spacing' => 'lg',
            'title_size' => 'xl',
            'surface' => 'glass',
            'align' => 'left',
            'button_variant' => 'primary',
        ],
        'contact_channels' => [
            'width' => 'regular',
            'spacing' => 'md',
            'title_size' => 'lg',
            'surface' => 'card',
            'align' => 'left',
            'button_variant' => 'secondary',
        ],
        'contact_form' => [
            'width' => 'regular',
            'spacing' => 'md',
            'title_size' => 'lg',
            'surface' => 'plain',
            'align' => 'left',
            'button_variant' => 'primary',
        ],
        'contact_pricing' => [
            'width' => 'regular',
            'spacing' => 'md',
            'title_size' => 'lg',
            'surface' => 'plain',
            'align' => 'left',
            'button_variant' => 'secondary',
        ],
        'contact_process' => [
            'width' => 'regular',
            'spacing' => 'md',
            'title_size' => 'lg',
            'surface' => 'card',
            'align' => 'left',
            'button_variant' => 'secondary',
        ],
        'contact_final' => [
            'width' => 'regular',
            'spacing' => 'lg',
            'title_size' => 'lg',
            'surface' => 'accent',
            'align' => 'left',
            'button_variant' => 'primary',
        ],
    ];

    /**
     * @var array<string, array<string, mixed>>
     */
    private const PAGE_DEFINITIONS = [
        'blog' => [
            'label' => 'Блог',
            'public_url' => '/blog',
            'page_title' => 'Блог',
            'meta_title' => 'Блог | HelpZaim',
            'meta_description' => 'Практические статьи по займам, оплате по реквизитам и возврату навязанных услуг.',
            'blocks' => [
                [
                    'type' => 'hero',
                    'is_enabled' => true,
                    'title' => 'Статьи, которые помогают сначала понять, а потом уже что-то делать',
                    'description' => 'Здесь не “полезный контент ради контента”. Здесь разборы того, что обычно всплывает в договорах, списаниях и переплатах.',
                    'primary_label' => 'Проверить договор',
                    'primary_url' => '/check',
                    'secondary_label' => 'Каталог МФО',
                    'secondary_url' => '/mfo',
                    'limit' => null,
                    'width' => 'wide',
                    'spacing' => 'lg',
                    'title_size' => 'xl',
                    'surface' => 'glass',
                    'align' => 'left',
                    'button_variant' => 'primary',
                ],
                [
                    'type' => 'topic_hubs',
                    'is_enabled' => true,
                    'title' => 'Точечные подборки',
                    'description' => 'Отдельные входные страницы под самые сильные сценарии: АО КИТ, ЕЮС, автокредитные допуслуги и страховки по банкам.',
                    'limit' => null,
                    'width' => 'wide',
                    'spacing' => 'md',
                    'title_size' => 'lg',
                    'surface' => 'card',
                    'align' => 'left',
                    'button_variant' => 'secondary',
                ],
                [
                    'type' => 'cluster_hubs',
                    'is_enabled' => true,
                    'title' => 'Подборки по темам',
                    'description' => 'Если хотите не просто листать общий блог, а зайти в одну тему глубже, начинайте с подборки: там уже собраны похожие статьи в одном месте.',
                    'limit' => 6,
                    'width' => 'wide',
                    'spacing' => 'md',
                    'title_size' => 'lg',
                    'surface' => 'plain',
                    'align' => 'left',
                    'button_variant' => 'secondary',
                ],
                [
                    'type' => 'featured_articles',
                    'is_enabled' => true,
                    'title' => 'С чего начать',
                    'description' => 'Три материала, которые быстрее всего дают картину по документам, суммам и следующему шагу.',
                    'title_cluster' => 'Сильные статьи по этой теме',
                    'description_cluster' => 'Короткий вход в тему: сначала базовые разборы, потом уже точечные страницы и документы.',
                    'limit' => 3,
                    'width' => 'wide',
                    'spacing' => 'md',
                    'title_size' => 'lg',
                    'surface' => 'card',
                    'align' => 'left',
                    'button_variant' => 'secondary',
                ],
                [
                    'type' => 'article_list',
                    'is_enabled' => true,
                    'title' => 'Все статьи',
                    'description' => 'Всего материалов:',
                    'title_cluster' => 'Все статьи по теме',
                    'limit' => null,
                    'width' => 'wide',
                    'spacing' => 'md',
                    'title_size' => 'lg',
                    'surface' => 'plain',
                    'align' => 'left',
                    'button_variant' => 'secondary',
                ],
            ],
        ],
        'cases' => [
            'label' => 'Кейсы',
            'public_url' => '/cases',
            'page_title' => 'Кейсы возврата',
            'meta_title' => 'Кейсы возврата денег по займам, страховкам и дополнительным услугам | HelpZaim',
            'meta_description' => 'Кейсы возврата денег по МФО, кредитам и ипотеке: суммы, важные детали в документах и итог по каждому договору.',
            'blocks' => [
                [
                    'type' => 'cases_hero',
                    'is_enabled' => true,
                    'title' => 'Показываем, что реально удаётся вернуть',
                    'description' => 'МФО, кредиты, ипотека, страховки и допуслуги. Ниже сумма возврата, что именно видно в документах, и итог по каждому кейсу без пустых обещаний.',
                    'primary_label' => 'Проверить договор',
                    'primary_url' => '/check',
                    'secondary_label' => 'Написать в Telegram',
                    'secondary_url' => null,
                    'limit' => null,
                    'width' => 'wide',
                    'spacing' => 'lg',
                    'title_size' => 'xl',
                    'surface' => 'glass',
                    'align' => 'center',
                    'button_variant' => 'primary',
                ],
                [
                    'type' => 'cases_featured',
                    'is_enabled' => true,
                    'title' => 'Показательные кейсы',
                    'description' => 'Начните с историй, где сумма и логика возврата читаются особенно ясно: видно, что именно нашли в документах, и какой получился итог.',
                    'limit' => 3,
                    'width' => 'wide',
                    'spacing' => 'md',
                    'title_size' => 'lg',
                    'surface' => 'plain',
                    'align' => 'left',
                    'button_variant' => 'secondary',
                ],
                [
                    'type' => 'cases_benefits',
                    'is_enabled' => true,
                    'title' => 'Что видно по кейсам',
                    'description' => 'Важные ориентиры, которые помогают быстро понять, как читать похожую историю и где искать спорную сумму.',
                    'limit' => null,
                    'width' => 'wide',
                    'spacing' => 'md',
                    'title_size' => 'lg',
                    'surface' => 'card',
                    'align' => 'left',
                    'button_variant' => 'secondary',
                ],
                [
                    'type' => 'cases_catalog',
                    'is_enabled' => true,
                    'title' => 'Все кейсы',
                    'description' => 'Остальные истории собраны в одном каталоге: крупная сумма, короткое объяснение, главная деталь в документах и ссылка на полный разбор.',
                    'limit' => null,
                    'width' => 'wide',
                    'spacing' => 'md',
                    'title_size' => 'lg',
                    'surface' => 'plain',
                    'align' => 'left',
                    'button_variant' => 'secondary',
                ],
                [
                    'type' => 'cases_process',
                    'is_enabled' => true,
                    'title' => 'Как использовать кейсы с пользой',
                    'description' => 'Каталог работает как ориентир: сначала смотрите похожую историю, потом уже решаете, стоит ли сразу загружать свои документы.',
                    'limit' => null,
                    'width' => 'wide',
                    'spacing' => 'md',
                    'title_size' => 'lg',
                    'surface' => 'card',
                    'align' => 'left',
                    'button_variant' => 'secondary',
                ],
                [
                    'type' => 'cases_articles',
                    'is_enabled' => true,
                    'title' => 'Разборы, которые помогают читать кейсы точнее',
                    'description' => 'Если хотите понять не только сумму, но и логику возврата, сначала пройдитесь по этим статьям.',
                    'limit' => 3,
                    'width' => 'wide',
                    'spacing' => 'md',
                    'title_size' => 'lg',
                    'surface' => 'plain',
                    'align' => 'left',
                    'button_variant' => 'secondary',
                ],
                [
                    'type' => 'cases_final',
                    'is_enabled' => true,
                    'title' => 'Если кейс похожий, лучше сразу проверить свой договор',
                    'description' => 'Кейсы дают ориентир, но точная сумма всегда зависит от ваших документов. Если они уже под рукой, можно сразу открыть предварительный расчёт.',
                    'primary_label' => 'Проверить договор',
                    'primary_url' => '/check',
                    'secondary_label' => 'Написать в Telegram',
                    'secondary_url' => null,
                    'limit' => null,
                    'width' => 'regular',
                    'spacing' => 'lg',
                    'title_size' => 'lg',
                    'surface' => 'accent',
                    'align' => 'left',
                    'button_variant' => 'primary',
                ],
            ],
        ],
        'check' => [
            'label' => 'Проверка договора',
            'public_url' => '/check',
            'page_title' => 'Проверка договора',
            'meta_title' => 'Проверка договора | HelpZaim',
            'meta_description' => 'Загрузите договор, полис, выписку или скрины и сразу получите предварительный расчёт суммы к возврату.',
            'blocks' => [
                [
                    'type' => 'check_hero',
                    'is_enabled' => true,
                    'title' => 'Загрузите документы и нажмите проверить',
                    'description' => 'Подойдут ипотека, кредит и займ. Можно загрузить договор, полис, приложение, выписку, чек или скрин списания. Система сама соберёт всё в одну историю и покажет предварительную сумму к возврату.',
                    'limit' => null,
                    'width' => 'wide',
                    'spacing' => 'lg',
                    'title_size' => 'xl',
                    'surface' => 'glass',
                    'align' => 'center',
                    'button_variant' => 'primary',
                ],
                [
                    'type' => 'check_benefits',
                    'is_enabled' => true,
                    'title' => 'Почему такой формат удобнее',
                    'description' => 'Один экран для загрузки, быстрый предварительный расчёт и без лишних созвонов на старте.',
                    'limit' => null,
                    'width' => 'wide',
                    'spacing' => 'md',
                    'title_size' => 'lg',
                    'surface' => 'card',
                    'align' => 'left',
                    'button_variant' => 'secondary',
                ],
                [
                    'type' => 'check_sources',
                    'is_enabled' => true,
                    'title' => 'Где искать документы',
                    'description' => 'Если не уверены, какой файл здесь главный, это нормально. Чаще всего документы лежат в этих местах.',
                    'limit' => null,
                    'width' => 'wide',
                    'spacing' => 'md',
                    'title_size' => 'lg',
                    'surface' => 'plain',
                    'align' => 'left',
                    'button_variant' => 'secondary',
                ],
                [
                    'type' => 'check_final',
                    'is_enabled' => true,
                    'title' => 'Загрузите документы или начните с короткого теста',
                    'description' => 'Если документов пока нет под рукой, можно начать с короткого сценария без загрузки. Если они уже есть, лучше сразу открыть расчёт.',
                    'primary_label' => 'Проверить договор',
                    'primary_url' => '#upload-start',
                    'secondary_label' => 'Пройти тест',
                    'secondary_url' => '#quick-test-start',
                    'limit' => null,
                    'width' => 'regular',
                    'spacing' => 'lg',
                    'title_size' => 'lg',
                    'surface' => 'accent',
                    'align' => 'left',
                    'button_variant' => 'primary',
                ],
            ],
        ],
        'home' => [
            'label' => 'Главная',
            'public_url' => '/',
            'page_title' => 'Главная',
            'meta_title' => 'Верну деньги из договора займа или ипотеки | HelpZaim',
            'meta_description' => 'Страховки, подписки, дополнительные услуги и переплаты по ипотеке, кредитам и МФО. Сначала показываю сумму и структуру возврата, потом уже двигаемся дальше.',
            'blocks' => [
                [
                    'type' => 'home_hero',
                    'is_enabled' => true,
                    'title' => 'Взяли займ, кредит или ипотеку и теперь должны больше, чем вам пришло?',
                    'description' => '',
                    'width' => 'wide',
                    'spacing' => 'lg',
                    'title_size' => 'xl',
                    'surface' => 'glass',
                    'align' => 'center',
                    'button_variant' => 'primary',
                    'limit' => null,
                ],
                [
                    'type' => 'home_benefits',
                    'is_enabled' => true,
                    'title' => 'Почему это удобно',
                    'description' => 'Коротко о том, почему старт через загрузку договора или тест работает спокойнее и понятнее.',
                    'width' => 'wide',
                    'spacing' => 'md',
                    'title_size' => 'lg',
                    'surface' => 'card',
                    'align' => 'left',
                    'button_variant' => 'secondary',
                    'limit' => null,
                ],
                [
                    'type' => 'home_cases',
                    'is_enabled' => true,
                    'title' => 'Реальные кейсы',
                    'description' => 'Короткие карточки с категорией, суммой и подтверждающими скринами без визуального шума.',
                    'width' => 'wide',
                    'spacing' => 'md',
                    'title_size' => 'lg',
                    'surface' => 'plain',
                    'align' => 'left',
                    'button_variant' => 'secondary',
                    'limit' => 6,
                ],
                [
                    'type' => 'home_process',
                    'is_enabled' => true,
                    'title' => 'Как это работает',
                    'description' => 'Сценарий остаётся простым: загрузили договор, увидели предварительную сумму и только потом решаете, идти дальше или нет.',
                    'width' => 'wide',
                    'spacing' => 'md',
                    'title_size' => 'lg',
                    'surface' => 'card',
                    'align' => 'left',
                    'button_variant' => 'secondary',
                    'limit' => null,
                ],
                [
                    'type' => 'home_articles',
                    'is_enabled' => true,
                    'title' => 'Статьи',
                    'description' => 'Короткие разборы по МФО, страховкам, лицензиям и дополнительным услугам.',
                    'width' => 'wide',
                    'spacing' => 'md',
                    'title_size' => 'lg',
                    'surface' => 'plain',
                    'align' => 'left',
                    'button_variant' => 'secondary',
                    'limit' => 3,
                ],
                [
                    'type' => 'home_final',
                    'is_enabled' => true,
                    'title' => 'Брали микрозаймы или кредиты? Напишите мне, и я посмотрю, сколько денег можно вернуть.',
                    'description' => 'Можно сразу загрузить договор или просто написать мне в Telegram. Дальше я посмотрю документы и скажу, есть ли нормальная перспектива возврата.',
                    'primary_label' => 'Проверить договор',
                    'primary_url' => '/check',
                    'secondary_label' => 'Написать мне',
                    'secondary_url' => null,
                    'width' => 'regular',
                    'spacing' => 'lg',
                    'title_size' => 'lg',
                    'surface' => 'accent',
                    'align' => 'left',
                    'button_variant' => 'primary',
                    'limit' => null,
                ],
            ],
        ],
        'faq' => [
            'label' => 'FAQ',
            'public_url' => '/faq',
            'page_title' => 'Частые вопросы',
            'meta_title' => 'Вопросы по МФО, кредитам и ипотеке | HelpZaim',
            'meta_description' => 'Простые ответы на вопросы про МФО, страховку по кредиту и ипотеке: с чего начинать, что присылать и почему сначала нужны документы.',
            'blocks' => [
                [
                    'type' => 'faq_hero',
                    'is_enabled' => true,
                    'title' => 'Вот что обычно спрашивают до первого сообщения',
                    'description' => 'Если коротко: сначала договоры и списания, потом уже разговор о перспективах. Ниже собраны вопросы, на которых люди чаще всего стопорятся.',
                    'width' => 'wide',
                    'spacing' => 'lg',
                    'title_size' => 'xl',
                    'surface' => 'glass',
                    'align' => 'left',
                    'button_variant' => 'primary',
                    'limit' => null,
                ],
                [
                    'type' => 'faq_topics',
                    'is_enabled' => true,
                    'title' => 'Если вопрос уже упирается в конкретную историю',
                    'description' => 'Быстрые входы в направления, если вы уже понимаете, про что именно у вас вопрос.',
                    'width' => 'regular',
                    'spacing' => 'md',
                    'title_size' => 'lg',
                    'surface' => 'plain',
                    'align' => 'left',
                    'button_variant' => 'secondary',
                    'limit' => null,
                ],
                [
                    'type' => 'faq_items',
                    'is_enabled' => true,
                    'title' => 'До первого сообщения обычно спрашивают вот это',
                    'description' => 'Базовые вопросы, которые почти всегда возникают до отправки договора.',
                    'width' => 'regular',
                    'spacing' => 'md',
                    'title_size' => 'lg',
                    'surface' => 'card',
                    'align' => 'left',
                    'button_variant' => 'secondary',
                    'limit' => null,
                ],
                [
                    'type' => 'faq_analysis',
                    'is_enabled' => true,
                    'title' => 'Почему сначала нужен договор',
                    'description' => 'Это не попытка усложнить жизнь. Просто без документов нельзя честно понять ни сумму, ни адресата, ни перспективу.',
                    'width' => 'regular',
                    'spacing' => 'md',
                    'title_size' => 'lg',
                    'surface' => 'plain',
                    'align' => 'left',
                    'button_variant' => 'secondary',
                    'limit' => null,
                ],
                [
                    'type' => 'faq_final',
                    'is_enabled' => true,
                    'title' => 'Если ваш вопрос не укладывается в один абзац, лучше просто показать документы',
                    'description' => 'FAQ даёт общую рамку, но не заменяет разбор конкретного договора. Если ситуация мутная, лучше начинать не с догадок.',
                    'primary_label' => 'Отправить договор',
                    'primary_url' => '/contact#lead-start',
                    'secondary_label' => 'Открыть блог',
                    'secondary_url' => '/blog',
                    'width' => 'regular',
                    'spacing' => 'lg',
                    'title_size' => 'lg',
                    'surface' => 'accent',
                    'align' => 'left',
                    'button_variant' => 'primary',
                    'limit' => null,
                ],
            ],
        ],
        'contact' => [
            'label' => 'Контакты',
            'public_url' => '/contact',
            'page_title' => 'Контакты',
            'meta_title' => 'Связаться и отправить документы на проверку | HelpZaim',
            'meta_description' => 'Отправьте документы на предварительную проверку по возврату переплаты по МФО, страховки по кредиту или ипотеке. Сначала оценка документов, потом формат помощи и стоимость.',
            'blocks' => [
                [
                    'type' => 'contact_hero',
                    'is_enabled' => true,
                    'title' => 'Лучше прислать договор, чем долго пересказывать историю по памяти',
                    'description' => 'Если под рукой есть договор, полис, выписка или скрин оплаты, пришлите их сразу. Так быстрее становится понятно, есть ли тут вообще рабочая история.',
                    'width' => 'wide',
                    'spacing' => 'lg',
                    'title_size' => 'xl',
                    'surface' => 'glass',
                    'align' => 'left',
                    'button_variant' => 'primary',
                    'limit' => null,
                ],
                [
                    'type' => 'contact_channels',
                    'is_enabled' => true,
                    'title' => 'Можно начать с одного сообщения',
                    'description' => 'Показываем сразу, куда писать и по какому каналу удобнее отправить документы.',
                    'width' => 'regular',
                    'spacing' => 'md',
                    'title_size' => 'lg',
                    'surface' => 'card',
                    'align' => 'left',
                    'button_variant' => 'secondary',
                    'limit' => null,
                ],
                [
                    'type' => 'contact_form',
                    'is_enabled' => true,
                    'title' => 'Оставьте заявку и приложите документы, если они уже под рукой',
                    'description' => 'Если сумма пока непонятна, это нормально. Для микрозаймов и страховых продуктов её часто удаётся определить только после просмотра договора и списаний.',
                    'width' => 'regular',
                    'spacing' => 'md',
                    'title_size' => 'lg',
                    'surface' => 'plain',
                    'align' => 'left',
                    'button_variant' => 'primary',
                    'limit' => null,
                ],
                [
                    'type' => 'contact_pricing',
                    'is_enabled' => true,
                    'title' => 'Почему цену говорю после просмотра',
                    'description' => 'Это не уход от ответа. Просто у одного человека одна понятная услуга, а у другого три файла, несколько списаний и спорная сумма. Это разная работа.',
                    'width' => 'regular',
                    'spacing' => 'md',
                    'title_size' => 'lg',
                    'surface' => 'plain',
                    'align' => 'left',
                    'button_variant' => 'secondary',
                    'limit' => null,
                ],
                [
                    'type' => 'contact_process',
                    'is_enabled' => true,
                    'title' => 'Путь начинается не с оплаты, а с понимания, что у вас в документах',
                    'description' => 'Сначала документы и оценка, потом уже понятный формат помощи по вашему кейсу.',
                    'width' => 'regular',
                    'spacing' => 'md',
                    'title_size' => 'lg',
                    'surface' => 'card',
                    'align' => 'left',
                    'button_variant' => 'secondary',
                    'limit' => null,
                ],
                [
                    'type' => 'contact_final',
                    'is_enabled' => true,
                    'title' => 'Если документы уже на руках, лучше сразу начать с них, а не тратить время на чужие шаблоны',
                    'description' => 'Даже если история выглядит типовой, по сумме, адресату и набору бумаг нюансы почти всегда разные. Поэтому первый шаг здесь — разбор, а не легенда.',
                    'primary_label' => 'Написать в Telegram',
                    'primary_url' => null,
                    'secondary_label' => 'Открыть блог',
                    'secondary_url' => '/blog',
                    'width' => 'regular',
                    'spacing' => 'lg',
                    'title_size' => 'lg',
                    'surface' => 'accent',
                    'align' => 'left',
                    'button_variant' => 'primary',
                    'limit' => null,
                ],
            ],
        ],
    ];

    /**
     * @var array<string, string>
     */
    private const BLOCK_LABELS = [
        'hero' => 'Верхний блок',
        'topic_hubs' => 'Точечные подборки',
        'cluster_hubs' => 'Подборки по темам',
        'featured_articles' => 'Подборка сильных статей',
        'article_list' => 'Список статей',
        'cases_hero' => 'Hero кейсов',
        'cases_featured' => 'Показательные кейсы',
        'cases_benefits' => 'Что видно по кейсам',
        'cases_catalog' => 'Каталог кейсов',
        'cases_process' => 'Как использовать кейсы',
        'cases_articles' => 'Связанные статьи',
        'cases_final' => 'Финальный CTA кейсов',
        'check_hero' => 'Hero проверки',
        'check_benefits' => 'Преимущества проверки',
        'check_sources' => 'Где искать документы',
        'check_final' => 'Финальный CTA проверки',
        'home_hero' => 'Hero главной',
        'home_benefits' => 'Преимущества на главной',
        'home_cases' => 'Кейсы на главной',
        'home_process' => 'Как это работает на главной',
        'home_articles' => 'Статьи на главной',
        'home_final' => 'Финальный CTA главной',
        'faq_hero' => 'Hero FAQ',
        'faq_topics' => 'Направления FAQ',
        'faq_items' => 'Вопросы FAQ',
        'faq_analysis' => 'Разбор FAQ',
        'faq_final' => 'Финальный CTA FAQ',
        'contact_hero' => 'Hero контактов',
        'contact_channels' => 'Каналы связи',
        'contact_form' => 'Форма заявки',
        'contact_pricing' => 'Блок о цене',
        'contact_process' => 'Процесс работы',
        'contact_final' => 'Финальный CTA контактов',
    ];

    /**
     * @var list<string>
     */
    private const ARTICLE_SELECTION_TYPES = [
        'featured_articles',
        'article_list',
        'cases_articles',
        'home_articles',
    ];

    /**
     * @var list<string>
     */
    private const CASE_SELECTION_TYPES = [
        'cases_featured',
        'cases_catalog',
        'home_cases',
    ];

    /**
     * @return list<array<string, mixed>>
     */
    public function pages(): array
    {
        $pages = [];

        foreach (self::PAGE_DEFINITIONS as $key => $definition) {
            $pages[] = [
                'key' => $key,
                'label' => $definition['label'],
                'public_url' => $definition['public_url'],
            ];
        }

        return $pages;
    }

    /**
     * @return array<string, mixed>|null
     */
    public function page(string $key): ?array
    {
        $key = trim($key);
        $definition = self::PAGE_DEFINITIONS[$key] ?? null;

        if (! is_array($definition)) {
            return null;
        }

        $layout = null;

        if (Schema::hasTable('content_page_layouts')) {
            $layout = ContentPageLayout::query()->where('page_key', $key)->first();
        }

        $payload = [
            'key' => $key,
            'label' => $definition['label'],
            'public_url' => $definition['public_url'],
            'page_title' => $this->valueOrDefault($layout?->page_title, $definition['page_title']),
            'meta_title' => $this->valueOrDefault($layout?->meta_title, $definition['meta_title']),
            'meta_description' => $this->valueOrDefault($layout?->meta_description, $definition['meta_description']),
            'blocks' => $this->normalizeBlocks(
                is_array($layout?->blocks) ? $layout->blocks : ($definition['blocks'] ?? [])
            ),
        ];

        return $payload;
    }

    /**
     * @return array<string, mixed>
     */
    public function defaultPage(string $key): array
    {
        $page = $this->page($key);

        if (! is_array($page)) {
            abort(404);
        }

        return $page;
    }

    /**
     * @return array<string, string>
     */
    public function blockTypes(): array
    {
        return self::BLOCK_LABELS;
    }

    /**
     * @return array<string, string>
     */
    public function pageBlockTypes(string $key): array
    {
        $definition = self::PAGE_DEFINITIONS[$key] ?? null;

        if (! is_array($definition)) {
            return [];
        }

        $types = [];

        foreach (($definition['blocks'] ?? []) as $block) {
            if (! is_array($block)) {
                continue;
            }

            $type = trim((string) ($block['type'] ?? ''));

            if ($type === '' || ! isset(self::BLOCK_LABELS[$type])) {
                continue;
            }

            $types[$type] = self::BLOCK_LABELS[$type];
        }

        return $types;
    }

    /**
     * @return list<string>
     */
    public function articleSelectionBlockTypes(): array
    {
        return self::ARTICLE_SELECTION_TYPES;
    }

    /**
     * @return list<string>
     */
    public function caseSelectionBlockTypes(): array
    {
        return self::CASE_SELECTION_TYPES;
    }

    /**
     * @return array<string, array<string, string>>
     */
    public function visualOptions(): array
    {
        return [
            'width' => self::WIDTH_OPTIONS,
            'spacing' => self::SPACING_OPTIONS,
            'title_size' => self::TITLE_SIZE_OPTIONS,
            'surface' => self::SURFACE_OPTIONS,
            'align' => self::ALIGN_OPTIONS,
            'button_variant' => self::BUTTON_VARIANT_OPTIONS,
        ];
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    public function save(string $key, array $payload): ContentPageLayout
    {
        $page = ContentPageLayout::query()->firstOrNew([
            'page_key' => $key,
        ]);

        $page->fill([
            'page_title' => $this->nullableString($payload['page_title'] ?? null),
            'meta_title' => $this->nullableString($payload['meta_title'] ?? null),
            'meta_description' => $this->nullableString($payload['meta_description'] ?? null),
            'blocks' => $this->normalizeBlocks(is_array($payload['blocks'] ?? null) ? $payload['blocks'] : []),
        ]);
        $page->save();

        return $page;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function normalizeBlocks(array $blocks): array
    {
        $normalized = [];

        foreach ($blocks as $block) {
            if (! is_array($block)) {
                continue;
            }

            $type = trim((string) ($block['type'] ?? ''));

            if (! isset(self::BLOCK_LABELS[$type])) {
                continue;
            }

            $normalized[] = [
                'type' => $type,
                'type_label' => self::BLOCK_LABELS[$type],
                'is_enabled' => (bool) ($block['is_enabled'] ?? false),
                'title' => $this->nullableString($block['title'] ?? null),
                'description' => $this->nullableString($block['description'] ?? null),
                'title_cluster' => $this->nullableString($block['title_cluster'] ?? null),
                'description_cluster' => $this->nullableString($block['description_cluster'] ?? null),
                'primary_label' => $this->nullableString($block['primary_label'] ?? null),
                'primary_url' => $this->nullableString($block['primary_url'] ?? null),
                'secondary_label' => $this->nullableString($block['secondary_label'] ?? null),
                'secondary_url' => $this->nullableString($block['secondary_url'] ?? null),
                'limit' => is_numeric($block['limit'] ?? null) ? max(1, (int) $block['limit']) : null,
                'selected_article_slugs' => $this->normalizeSlugList($block['selected_article_slugs'] ?? []),
                'selected_case_slugs' => $this->normalizeSlugList($block['selected_case_slugs'] ?? []),
                'width' => $this->enumOrDefault($block['width'] ?? null, self::WIDTH_OPTIONS, $this->blockVisualDefault($type, 'width')),
                'spacing' => $this->enumOrDefault($block['spacing'] ?? null, self::SPACING_OPTIONS, $this->blockVisualDefault($type, 'spacing')),
                'title_size' => $this->enumOrDefault($block['title_size'] ?? null, self::TITLE_SIZE_OPTIONS, $this->blockVisualDefault($type, 'title_size')),
                'surface' => $this->enumOrDefault($block['surface'] ?? null, self::SURFACE_OPTIONS, $this->blockVisualDefault($type, 'surface')),
                'align' => $this->enumOrDefault($block['align'] ?? null, self::ALIGN_OPTIONS, $this->blockVisualDefault($type, 'align')),
                'button_variant' => $this->enumOrDefault($block['button_variant'] ?? null, self::BUTTON_VARIANT_OPTIONS, $this->blockVisualDefault($type, 'button_variant')),
            ];
        }

        return $normalized;
    }

    private function blockVisualDefault(string $type, string $key): string
    {
        return self::BLOCK_VISUAL_DEFAULTS[$type][$key] ?? match ($key) {
            'width' => 'wide',
            'spacing' => 'md',
            'title_size' => 'lg',
            'surface' => 'plain',
            'align' => 'left',
            'button_variant' => 'secondary',
            default => '',
        };
    }

    private function nullableString(mixed $value): ?string
    {
        if (! is_scalar($value)) {
            return null;
        }

        $value = trim((string) $value);

        return $value !== '' ? $value : null;
    }

    private function valueOrDefault(?string $value, string $default): string
    {
        $value = $this->nullableString($value);

        return $value ?? $default;
    }

    /**
     * @param  array<string, string>  $allowed
     */
    private function enumOrDefault(mixed $value, array $allowed, string $default): string
    {
        $value = $this->nullableString($value);

        if ($value !== null && isset($allowed[$value])) {
            return $value;
        }

        return $default;
    }

    /**
     * @return list<string>
     */
    private function normalizeSlugList(mixed $value): array
    {
        if (! is_array($value)) {
            return [];
        }

        $slugs = [];

        foreach ($value as $item) {
            $slug = $this->nullableString($item);

            if ($slug === null || isset($slugs[$slug])) {
                continue;
            }

            $slugs[$slug] = $slug;
        }

        return array_values($slugs);
    }
}
