<?php

namespace App\Http\Controllers;

use App\Models\LeadRequest;
use App\Services\ArticleCatalogService;
use App\Services\BankCatalogService;
use App\Services\CaseCatalogService;
use App\Services\PageLayoutService;
use Illuminate\Http\JsonResponse;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

class PublicPageController extends Controller
{
    public function home(CaseCatalogService $cases, BankCatalogService $banks, ArticleCatalogService $articles, PageLayoutService $pageLayouts): View
    {
        $homeContent = $this->buildHomeContent($cases, $articles, $pageLayouts);

        return view('pages.home', [
            'publicPage' => $this->homePage(),
            'serviceOptions' => $this->serviceOptions(),
            'featuredBanks' => array_slice($banks->all(), 0, 8),
            ...$homeContent,
        ]);
    }

    public function homeMore(
        Request $request,
        string $section,
        CaseCatalogService $cases,
        ArticleCatalogService $articles,
        PageLayoutService $pageLayouts,
    ): JsonResponse {
        $section = trim($section);

        abort_unless(in_array($section, ['cases', 'articles'], true), 404);

        $homeContent = $this->buildHomeContent($cases, $articles, $pageLayouts);
        $offset = max(0, (int) $request->integer('offset', 0));
        $limit = max(1, min(12, (int) $request->integer('limit', 3)));

        $items = $section === 'cases'
            ? array_slice($homeContent['homeCasesPool'], $offset, $limit)
            : array_slice($homeContent['homeArticlesPool'], $offset, $limit);

        $html = $section === 'cases'
            ? view('pages.home._case-cards', ['cases' => $items])->render()
            : view('pages.home._article-cards', ['articles' => $items])->render();

        $nextOffset = $offset + count($items);
        $total = $section === 'cases'
            ? count($homeContent['homeCasesPool'])
            : count($homeContent['homeArticlesPool']);

        return response()->json([
            'html' => $html,
            'next_offset' => $nextOffset,
            'has_more' => $nextOffset < $total,
        ]);
    }

    public function faq(PageLayoutService $pageLayouts): View
    {
        return view('pages.faq', [
            'faqPage' => $this->faqPage(),
            'serviceOptions' => $this->serviceOptions(),
            'pageLayout' => $pageLayouts->defaultPage('faq'),
        ]);
    }

    public function contact(Request $request, PageLayoutService $pageLayouts): View
    {
        $serviceOptions = $this->serviceOptions();
        $serviceKey = $this->sanitizeServiceKey($request->query('service'), array_keys($serviceOptions));

        return view('pages.contact', [
            'contactPage' => $this->contactPage(),
            'serviceOptions' => $serviceOptions,
            'pageLayout' => $pageLayouts->defaultPage('contact'),
            'leadDraft' => [
                'service' => $serviceKey,
                'service_label' => $serviceKey !== null ? ($serviceOptions[$serviceKey] ?? null) : null,
                'amount' => $this->cleanText($request->query('amount'), 120),
                'contact' => $this->cleanText($request->query('contact'), 255),
                'comment' => $this->cleanText($request->query('comment'), 1000),
                'source_page' => $this->cleanText($request->query('source_page'), 255),
            ],
        ]);
    }

    public function mfoOverpayment(): View
    {
        return view('pages.services-mfo-overpayment', [
            'page' => $this->mfoOverpaymentPage(),
            'serviceOptions' => $this->serviceOptions(),
        ]);
    }

    public function creditInsurance(): View
    {
        return view('pages.services-credit-insurance', [
            'page' => $this->creditInsurancePage(),
            'serviceOptions' => $this->serviceOptions(),
        ]);
    }

    public function mortgageInsurance(): View
    {
        return view('pages.services-mortgage-insurance', [
            'page' => $this->mortgageInsurancePage(),
            'serviceOptions' => $this->serviceOptions(),
        ]);
    }

    /**
     * @return array<string, string>
     */
    private function serviceOptions(): array
    {
        return LeadRequest::serviceOptions();
    }

    /**
     * @return array<string, mixed>
     */
    private function buildHomeContent(
        CaseCatalogService $cases,
        ArticleCatalogService $articles,
        PageLayoutService $pageLayouts,
    ): array {
        $pageLayout = $pageLayouts->defaultPage('home');
        $curatedCaseBlocks = [];
        $curatedArticleBlocks = [];
        $homeBlocks = is_array($pageLayout['blocks'] ?? null) ? $pageLayout['blocks'] : [];
        $enabledBlocksByType = [];

        foreach ($homeBlocks as $index => $block) {
            if (! is_array($block)) {
                continue;
            }

            $articleSlugs = is_array($block['selected_article_slugs'] ?? null) ? $block['selected_article_slugs'] : [];
            $caseSlugs = is_array($block['selected_case_slugs'] ?? null) ? $block['selected_case_slugs'] : [];

            if ($articleSlugs !== []) {
                $curatedArticleBlocks[$index] = $articles->pickBySlugs($articleSlugs);
            }

            if ($caseSlugs !== []) {
                $curatedCaseBlocks[$index] = $cases->pickBySlugs($caseSlugs);
            }

            if (empty($block['is_enabled'])) {
                continue;
            }

            $type = (string) ($block['type'] ?? '');
            if ($type !== '' && ! array_key_exists($type, $enabledBlocksByType)) {
                $enabledBlocksByType[$type] = ['config' => $block, 'index' => $index];
            }
        }

        $casesBlock = $enabledBlocksByType['home_cases']['config'] ?? null;
        $articlesBlock = $enabledBlocksByType['home_articles']['config'] ?? null;
        $casesBlockIndex = $enabledBlocksByType['home_cases']['index'] ?? null;
        $articlesBlockIndex = $enabledBlocksByType['home_articles']['index'] ?? null;

        $defaultCases = $cases->featured(5);
        $defaultArticles = $articles->homeFeatured();

        $caseSelection = is_int($casesBlockIndex)
            ? ($curatedCaseBlocks[$casesBlockIndex] ?? $defaultCases)
            : $defaultCases;
        $articleSelection = is_int($articlesBlockIndex)
            ? ($curatedArticleBlocks[$articlesBlockIndex] ?? $defaultArticles)
            : $defaultArticles;

        $hasCuratedCases = is_int($casesBlockIndex)
            && is_array($homeBlocks[$casesBlockIndex]['selected_case_slugs'] ?? null)
            && ($homeBlocks[$casesBlockIndex]['selected_case_slugs'] ?? []) !== [];
        $hasCuratedArticles = is_int($articlesBlockIndex)
            && is_array($homeBlocks[$articlesBlockIndex]['selected_article_slugs'] ?? null)
            && ($homeBlocks[$articlesBlockIndex]['selected_article_slugs'] ?? []) !== [];

        $homeCasesPool = $hasCuratedCases ? $caseSelection : $this->mergeBySlug($caseSelection, $cases->all());
        $homeArticlesPool = $hasCuratedArticles ? $articleSelection : $this->mergeBySlug($articleSelection, $articles->all());

        $visibleCases = array_slice($caseSelection, 0, $this->resolveVisibleLimit($casesBlock, count($caseSelection)));
        $visibleArticles = array_slice($articleSelection, 0, $this->resolveVisibleLimit($articlesBlock, count($articleSelection)));

        return [
            'pageLayout' => $pageLayout,
            'curatedArticleBlocks' => $curatedArticleBlocks,
            'curatedCaseBlocks' => $curatedCaseBlocks,
            'featuredCases' => $defaultCases,
            'featuredArticles' => $defaultArticles,
            'selectedHomeCases' => $visibleCases,
            'selectedHomeArticles' => $visibleArticles,
            'homeCasesPool' => $homeCasesPool,
            'homeArticlesPool' => $homeArticlesPool,
            'homeCasesChunkSize' => 3,
            'homeArticlesChunkSize' => 3,
        ];
    }

    /**
     * @param  array<int, array<string, mixed>>  $primary
     * @param  array<int, array<string, mixed>>  $secondary
     * @return array<int, array<string, mixed>>
     */
    private function mergeBySlug(array $primary, array $secondary): array
    {
        $merged = [];

        foreach (array_merge($primary, $secondary) as $item) {
            if (! is_array($item)) {
                continue;
            }

            $slug = trim((string) ($item['slug'] ?? ''));
            if ($slug === '' || isset($merged[$slug])) {
                continue;
            }

            $merged[$slug] = $item;
        }

        return array_values($merged);
    }

    /**
     * @param  array<string, mixed>|null  $block
     */
    private function resolveVisibleLimit(?array $block, int $fallback): int
    {
        if (! is_array($block)) {
            return max(1, $fallback);
        }

        if (! is_numeric($block['limit'] ?? null)) {
            return max(1, $fallback);
        }

        return max(1, (int) $block['limit']);
    }

    /**
     * @return array<string, mixed>
     */
    private function homePage(): array
    {
        return [
            'meta' => [
                'title' => 'Проверка договоров по МФО, кредитам и ипотеке | HelpZaim',
                'description' => 'Разбор договоров по МФО, кредитам и ипотеке. Сначала документы, потом честный ответ: есть ли смысл вообще что-то возвращать.',
            ],
            'hero' => [
                'eyebrow' => 'Проверка договоров и возврат денег',
                'title' => 'Разбираю договор и говорю, можно ли вернуть деньги',
                'description' => 'Я сама однажды заплатила 38 500 рублей за претензию на три страницы и потом быстро поняла, что документ был почти типовой. После этого я села и разобралась, как реально устроены возвраты по МФО, кредитным страховкам и ипотеке. Здесь всё проще: сначала я смотрю документы, потом говорю, есть ли смысл вообще этим заниматься.',
                'primary' => ['label' => 'Отправить документы', 'href' => '#lead-start'],
                'secondary' => ['label' => 'Посмотреть разборы', 'href' => route('blog.index')],
                'tertiary' => ['label' => 'Как это работает', 'href' => '#process'],
                'points' => [
                    'МФО и навязанные услуги',
                    'Страховка по кредиту',
                    'Страховка по ипотеке',
                ],
            ],
            'services' => [
                [
                    'eyebrow' => 'МФО',
                    'title' => 'Возврат переплаты по МФО',
                    'description' => 'Подписки, телемедицина, юрист, смс, страховка и всё то, что любят прикрутить к займу. Часто люди даже не знают точную сумму, пока не открыть все файлы.',
                    'href' => route('service.mfo-overpayment'),
                    'cta' => 'Разобрать МФО',
                ],
                [
                    'eyebrow' => 'Кредит',
                    'title' => 'Возврат страховки по кредиту',
                    'description' => 'Когда страховку оформили вместе с кредитом, а потом стало непонятно, можно ли вернуть деньги и что будет со ставкой.',
                    'href' => route('service.credit-insurance'),
                    'cta' => 'Разобрать кредит',
                ],
                [
                    'eyebrow' => 'Ипотека',
                    'title' => 'Возврат страховки по ипотеке',
                    'description' => 'Истории, где на кону уже не пара тысяч, а 200–500 тысяч рублей. Здесь особенно опасно действовать по шаблону и на эмоциях.',
                    'href' => route('service.mortgage-insurance'),
                    'cta' => 'Разобрать ипотеку',
                ],
            ],
            'trust' => [
                [
                    'title' => 'Не продаю воздух до документов',
                    'description' => 'Если история слабая, я так и скажу. Не вижу смысла продавать человеку работу только потому, что он уже и так потерял деньги.',
                ],
                [
                    'title' => 'Можно начать с одного сообщения',
                    'description' => 'Не нужен длинный созвон и не нужно красиво пересказывать историю. Достаточно договора, выписки или скрина списания и пары строк по сути.',
                ],
                [
                    'title' => 'Нормально, если вы не понимаете бумаги',
                    'description' => 'Большинство людей и приходят именно потому, что в документах всё перемешано: договор, полис, заявление, услуги, списания.',
                ],
                [
                    'title' => 'Смотрю документы лично',
                    'description' => 'Здесь нет колл-центра и лишней легенды. Я сам смотрю документы и говорю, есть ли по ним нормальная перспектива возврата.',
                ],
            ],
            'process' => [
                [
                    'label' => '01',
                    'title' => 'Вы присылаете документы',
                    'description' => 'Договор, полис, заявление, выписку, скрин списания — что есть. Если по одному кейсу несколько файлов, присылаете всё.',
                ],
                [
                    'label' => '02',
                    'title' => 'Я смотрю, что у вас вообще произошло',
                    'description' => 'Что подключили, кто получил деньги, на какую сумму и есть ли по бумагам нормальная перспектива.',
                ],
                [
                    'label' => '03',
                    'title' => 'Говорю, есть ли смысл идти дальше',
                    'description' => 'Без шоу и без “вернём всем”. Если история рабочая, это видно. Если нет — тоже скажу прямо.',
                ],
                [
                    'label' => '04',
                    'title' => 'Если смысл есть — работаем дальше',
                    'description' => 'Тогда уже собираем пакет под ваш конкретный случай, а не просто ещё один шаблон ради вида.',
                ],
            ],
            'pricing' => [
                'title' => 'По деньгам',
                'description' => 'Я не ставлю одну цену “для всех”. Иногда хватает одного точного документа, а иногда нужен нормальный пакет — поэтому цену говорю после просмотра.',
                'tiers' => [
                    [
                        'title' => 'МФО',
                        'description' => 'Обычно это дешёвый сегмент. Логика простая: проще заплатить 500–1000 ₽ и не ковыряться самому.',
                    ],
                    [
                        'title' => 'Кредиты и страховки',
                        'description' => 'Средний чек. Здесь уже важнее сам договор, полис и то, как оформлено согласие на страховку.',
                    ],
                    [
                        'title' => 'Ипотека',
                        'description' => 'Это дорогой сегмент. Если речь о большой сумме, цена работы уже совсем другая и обсуждается только после просмотра документов.',
                    ],
                ],
            ],
            'qualification' => [
                'title' => 'Почему сначала нужно посмотреть договор',
                'description' => 'Потому что две внешне одинаковые истории могут отличаться на сотни тысяч рублей. Где-то страховка реально подключена. Где-то деньги ушли посреднику. Где-то по одному займу вообще два файла, и всё важное лежит во втором.',
                'items' => [
                    'По МФО люди часто вообще не знают точную сумму переплаты, пока не открыть договор и списания.',
                    'По кредитам вопрос обычно не в слове “страховка”, а в том, как именно это оформлено.',
                    'По ипотеке цена ошибки слишком высокая, чтобы работать на эмоциях и по чужим советам.',
                    'Назвать цену без документов — это гадание, а не работа.',
                ],
            ],
            'faq' => [
                [
                    'question' => 'Если меня уже один раз развели на “юридической помощи”, зачем мне снова кому-то писать?',
                    'answer' => 'Потому что здесь первый шаг — не “покупка услуги”, а документы и нормальная оценка. Не шоу и не уговоры, а проверка.',
                ],
                [
                    'question' => 'Не испортится ли кредитная история?',
                    'answer' => 'Сама проверка документов и оценка ситуации кредитную историю не портят. Дальше уже нужно смотреть, что именно написано в договоре, а не слушать страшилки.',
                ],
                [
                    'question' => 'Поднимут ли ставку?',
                    'answer' => 'Без договора на это нельзя честно ответить. Если кто-то говорит “точно нет” или “точно да” с порога, он просто угадывает.',
                ],
                [
                    'question' => 'Можно ли самому?',
                    'answer' => 'Иногда да. Но чаще всего люди застревают ещё до текста заявления: не понимают, что подключили, кому ушли деньги и какой документ вообще главный.',
                ],
                [
                    'question' => 'Если у меня по одному кейсу несколько файлов, это нормально?',
                    'answer' => 'Да. И это как раз важно. Очень часто всё нужное лежит не в первом документе, а во втором или третьем.',
                ],
            ],
            'final' => [
                'title' => 'Если вас уже один раз обули на страховке или на “помощи”, второй раз не надо идти вслепую',
                'description' => 'Сначала документы. Потом понятный ответ. Без пафоса, без легенды про “большую команду” и без лишнего шума.',
                'primary' => ['label' => 'Отправить документы', 'href' => route('contact').'#lead-start'],
                'secondary' => ['label' => 'Посмотреть блог', 'href' => route('blog.index')],
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function faqPage(): array
    {
        return [
            'meta' => [
                'title' => 'Вопросы по МФО, кредитам и ипотеке | HelpZaim',
                'description' => 'Простые ответы на вопросы про МФО, страховку по кредиту и ипотеке: с чего начинать, что присылать и почему сначала нужны документы.',
            ],
            'hero' => [
                'eyebrow' => 'Частые вопросы',
                'title' => 'Вот что обычно спрашивают до первого сообщения',
                'description' => 'Если коротко: сначала договоры и списания, потом уже разговор о перспективах. Ниже собрала вопросы, на которых люди чаще всего стопорятся.',
            ],
            'topics' => [
                [
                    'title' => 'Микрозаймы',
                    'description' => 'Возврат переплаты, подписок, страховок, телемедицины и других услуг, которые подключили вместе с займом.',
                    'href' => route('service.mfo-overpayment'),
                ],
                [
                    'title' => 'Кредиты',
                    'description' => 'Страховка по кредиту, период охлаждения, заявление на подключение услуги и адресат претензии.',
                    'href' => route('service.credit-insurance'),
                ],
                [
                    'title' => 'Ипотека',
                    'description' => 'Ипотечные страховки, крупные суммы и ситуации, где нельзя полагаться на общие советы без разбора комплекта документов.',
                    'href' => route('service.mortgage-insurance'),
                ],
            ],
            'faqs' => [
                [
                    'question' => 'Если в договоре куча мелких услуг, это вообще можно разобрать?',
                    'answer' => 'Да. Именно для этого и нужен разбор документов. По МФО и страховкам проблема обычно не в количестве бумаг, а в том, что человек не понимает, какая из них главная.',
                ],
                [
                    'question' => 'Если срок уже прошёл, это всё?',
                    'answer' => 'Не всегда. Важно смотреть не только срок, но и то, как подключили услугу, кому ушли деньги и что написано в бумагах.',
                ],
                [
                    'question' => 'Можно ли сначала просто показать документы?',
                    'answer' => 'Да. В этом и смысл первого шага — понять перспективу до лишних трат.',
                ],
                [
                    'question' => 'Почему нельзя просто назвать цену сразу?',
                    'answer' => 'Потому что два похожих кейса могут оказаться совершенно разными по деньгам и по объёму работы. Цена без документов — это цифра с потолка.',
                ],
                [
                    'question' => 'По ипотеке лучше присылать только полис или всё сразу?',
                    'answer' => 'Лучше всё сразу. По крупным суммам именно комплект документов показывает реальную картину.',
                ],
                [
                    'question' => 'Что лучше отправить в первом сообщении?',
                    'answer' => 'Договор, полис, заявление, чек, выписку или скрин списания. И пару строк по сути: что хотите вернуть и что вас смущает.',
                ],
                [
                    'question' => 'Это сайт-услуга или какой-то автоматический сервис?',
                    'answer' => 'Публичная часть — это вход в разбор. Дальше я смотрю документы уже по-человечески, а не через красивые обещания на сайте.',
                ],
            ],
            'analysis' => [
                'title' => 'Почему сначала нужен договор',
                'description' => 'Это не попытка усложнить жизнь. Просто без документов нельзя честно понять ни сумму, ни адресата, ни перспективу.',
                'items' => [
                    'У одного займа может быть несколько файлов и отдельные заявления на услуги.',
                    'По страховкам важны не слухи, а дата, полис, заявление и платежи.',
                    'По ипотеке цена ошибки выше, поэтому разбор нужен особенно спокойный.',
                ],
            ],
            'final' => [
                'title' => 'Если ваш вопрос не укладывается в один абзац, лучше просто показать документы',
                'description' => 'FAQ даёт общую рамку, но не заменяет разбор конкретного договора. Если ситуация мутная, лучше начинать не с догадок.',
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function contactPage(): array
    {
        $contactEmail = trim((string) config('security.owner.contact_email', ''));
        $contactTelegram = trim((string) config('security.owner.contact_telegram', ''));

        return [
            'meta' => [
                'title' => 'Связаться и отправить документы на проверку | HelpZaim',
                'description' => 'Отправьте документы на предварительную проверку по возврату переплаты по МФО, страховки по кредиту или ипотеке. Сначала оценка документов, потом формат помощи и стоимость.',
            ],
            'hero' => [
                'eyebrow' => 'Контакты и предварительная проверка',
                'title' => 'Лучше прислать договор, чем долго пересказывать историю по памяти',
                'description' => 'Если под рукой есть договор, полис, выписка или скрин оплаты, пришлите их сразу. Так быстрее становится понятно, есть ли тут вообще рабочая история.',
            ],
            'contacts' => [
                'email' => $contactEmail,
                'telegram' => $contactTelegram,
                'telegram_url' => $contactTelegram !== ''
                    ? (str_starts_with($contactTelegram, 'http') ? $contactTelegram : 'https://t.me/'.ltrim($contactTelegram, '@'))
                    : null,
            ],
            'checklist' => [
                'Какой это договор: МФО, кредит или ипотека.',
                'Что именно вы хотите вернуть: переплату, страховку, допуслугу.',
                'Есть ли у вас договор, полис, заявление на услугу, чек или выписка.',
                'Если договоров несколько, лучше прислать весь комплект по одному кейсу.',
            ],
            'pricing' => [
                'title' => 'Почему цену говорю после просмотра',
                'description' => 'Это не уход от ответа. Просто у одного человека одна понятная услуга, а у другого три файла, несколько списаний и спорная сумма. Это разная работа.',
                'items' => [
                    'По МФО сначала часто нужно вообще понять, сколько денег ушло сверху.',
                    'По кредитам важно увидеть договор, полис и заявление на страховку.',
                    'По ипотеке без документов нечестно обсуждать цену, когда суммы уже крупные.',
                ],
            ],
            'steps' => [
                [
                    'label' => '01',
                    'title' => 'Вы пишете и присылаете документы',
                    'description' => 'Можно начать с e-mail, Telegram или другого удобного контакта, если он указан ниже.',
                ],
                [
                    'label' => '02',
                    'title' => 'Я смотрю перспективу',
                    'description' => 'Разбираю, что можно вернуть, какие основания есть и хватает ли документов для следующего шага.',
                ],
                [
                    'label' => '03',
                    'title' => 'Озвучиваю формат помощи',
                    'description' => 'После анализа понятно, что именно делать дальше, какой нужен пакет и сколько займёт подготовка.',
                ],
                [
                    'label' => '04',
                    'title' => 'Переходим к работе',
                    'description' => 'Если ситуация рабочая, собираем пакет документов под ваш конкретный случай.',
                ],
            ],
            'final' => [
                'title' => 'Если документы уже на руках, лучше сразу начать с них, а не тратить время на чужие шаблоны',
                'description' => 'Даже если история выглядит типовой, по сумме, адресату и набору бумаг нюансы почти всегда разные. Поэтому первый шаг здесь — разбор, а не легенда.',
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function mfoOverpaymentPage(): array
    {
        return [
            'meta' => [
                'title' => 'Возврат переплаты по МФО | HelpZaim',
                'description' => 'Разбор договора по МФО, навязанных услуг и переплаты. Сначала смотрю документы и говорю, есть ли смысл вообще в это идти.',
                'canonical' => route('service.mfo-overpayment'),
            ],
            'hero' => [
                'eyebrow' => 'МФО и навязанные услуги',
                'title' => 'Если по микрозайму с вас вытянули больше, чем вы рассчитывали, давайте разберёмся, что именно вам навесили',
                'description' => 'По МФО деньги любят прятать не в одном месте, а сразу в нескольких: страховка, телемедицина, юрист, подписка, пакет услуг. Самое неприятное — человек часто даже не знает точную сумму, потому что по одному займу лежат два файла, три приложения и ещё что-то в личном кабинете.',
                'points' => [
                    'Страховка, подписки, телемедицина, юрист и другие допуслуги',
                    'По одному займу может быть несколько файлов',
                    'Часто точная сумма становится понятна только после разбора',
                ],
            ],
            'situations_title' => 'Когда обычно начинают разбираться',
            'situations' => [
                [
                    'title' => 'Взяли один займ, а денег ушло больше',
                    'description' => 'Человек думал, что оформляет займ на одну сумму, а потом увидел, что сверху появились ещё какие-то списания.',
                ],
                [
                    'title' => 'В бумагах куча услуг, но ничего не понятно',
                    'description' => 'В договоре перечислены телемедицина, юрист, подписки и ещё несколько позиций, и непонятно, что из этого реально подключено.',
                ],
                [
                    'title' => 'По одному займу несколько документов',
                    'description' => 'Отдельно договор, отдельно индивидуальные условия, отдельно заявление на услугу. И важные суммы часто лежат не в первом файле.',
                ],
            ],
            'documents_title' => 'Что лучше прислать на проверку',
            'documents' => [
                'Договор займа и индивидуальные условия.',
                'Заявление на дополнительные услуги, если оно есть.',
                'Чек, выписку или скрин списания.',
                'Скрин личного кабинета, если там видны услуги или суммы.',
                'Все файлы по одному займу, если их несколько.',
            ],
            'analysis_title' => 'Почему сначала нужно посмотреть договор',
            'analysis_description' => 'По микрозаймам люди очень часто уверены не в том, что у них реально есть. Кто-то думает, что оплатил одну страховку, а по факту там ещё три допуслуги. Кто-то видит список услуг и решает, что всё это можно вернуть, хотя согласие стоит только на одной позиции.',
            'analysis_items' => [
                'Сначала нужно понять, какие услуги были подключены реально.',
                'Потом — кому именно ушли деньги.',
                'Потом — на какую сумму вообще можно смотреть.',
            ],
            'signals' => [
                'галочка или автосогласие в заявлении',
                'оплата услуги за счёт заёмных средств',
                'отдельная оферта или приложение рядом с займом',
                'формулировка про “оказана в момент отправки материалов”',
            ],
            'process' => [
                [
                    'label' => '01',
                    'title' => 'Вы присылаете всё, что есть',
                    'description' => 'Не только основной договор, а весь комплект. По МФО это особенно важно.',
                ],
                [
                    'label' => '02',
                    'title' => 'Я раскладываю документы по полочкам',
                    'description' => 'Где основная сумма, где дополнительные услуги, где согласие, где фактические списания.',
                ],
                [
                    'label' => '03',
                    'title' => 'Говорю, что видно по документам',
                    'description' => 'Если сумма спорная — так и говорю. Если история рабочая — тоже говорю прямо.',
                ],
                [
                    'label' => '04',
                    'title' => 'Если есть смысл, идём дальше',
                    'description' => 'Под конкретный займ и конкретные услуги, а не по шаблону “для всех МФО сразу”.',
                ],
            ],
            'trust' => [
                [
                    'title' => 'Если точную сумму не знаете — это нормально',
                    'description' => 'По МФО это одна из самых частых историй. Иногда сумму удаётся собрать только после просмотра всех файлов и списаний.',
                ],
                [
                    'title' => 'Если по одному займу два файла — это тоже нормально',
                    'description' => 'Часто самый важный документ по МФО лежит не первым. Поэтому лучше присылать комплектом.',
                ],
                [
                    'title' => 'По МФО проблема обычно не в шаблоне претензии',
                    'description' => 'Самое сложное — понять, что вообще подключили, кому ушли деньги и на какую сумму.',
                ],
            ],
            'faq' => [
                [
                    'question' => 'Если по одному займу два договора, это важно?',
                    'answer' => 'Да. Очень. Условия и суммы часто раскиданы по разным файлам, и без второго документа картина может быть ложной.',
                ],
                [
                    'question' => 'Если в договоре нет слова “страховка”, вернуть всё равно можно?',
                    'answer' => 'Иногда да. По МФО деньги часто уходят не только за страховку, а ещё за подписки, сервисы и “помощь”.',
                ],
                [
                    'question' => 'Если договор уже старый, это всё?',
                    'answer' => 'Не всегда. Сначала нужно увидеть документы и понять, какая там вообще схема подключений и списаний.',
                ],
                [
                    'question' => 'Почему вы не называете цену сразу?',
                    'answer' => 'Потому что по МФО бывает два листа — и всё понятно. А бывает пять файлов, несколько получателей денег и мутная история с согласиями. Это разная работа.',
                ],
            ],
            'final' => [
                'title' => 'По МФО главная ошибка — думать, что “там всё равно копейки”',
                'description' => 'Когда начинаешь складывать все услуги по одному займу, сумма очень быстро перестаёт быть копейками. Если хотите понять это по своим документам, начните с короткой заявки.',
            ],
            'lead' => [
                'service_key' => 'mfo_overpayment',
                'submit' => 'Разобрать договор по МФО',
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function creditInsurancePage(): array
    {
        return [
            'meta' => [
                'title' => 'Возврат страховки по кредиту | HelpZaim',
                'description' => 'Разбор страховки по кредиту: договор, полис, заявление и платежи. Сначала документы, потом честный ответ, есть ли смысл идти дальше.',
                'canonical' => route('service.credit-insurance'),
            ],
            'hero' => [
                'eyebrow' => 'Страховка по кредиту',
                'title' => 'Если по кредиту вам тихо прикрутили страховку и теперь непонятно, можно ли что-то вернуть — давайте смотреть документы, а не слушать страшилки',
                'description' => 'По кредитам люди чаще всего приходят в одном и том же состоянии: злость, недоверие и полная путаница. Менеджер говорил одно, в бумагах другое, в интернете третье. Поэтому здесь всё начинается не с обещаний, а с договора, полиса, заявления и платежей.',
                'points' => [
                    'Проверяю, как именно оформили страховку',
                    'Смотрю, на что было согласие, а что просто “продавили”',
                    'Объясняю, есть ли по документам рабочая перспектива',
                ],
            ],
            'situations_title' => 'С какими историями обычно приходят',
            'situations' => [
                [
                    'title' => 'Страховка появилась вместе с кредитом',
                    'description' => 'Человек оформлял кредит быстро и уже потом понял, что сверху ушли деньги на страховой продукт.',
                ],
                [
                    'title' => 'Есть ощущение, что услугу навязали',
                    'description' => 'На словах — “так надо”, в документах — длинный пакет бумаг, где без разбора непонятно вообще ничего.',
                ],
                [
                    'title' => 'Страшно, что поднимут ставку',
                    'description' => 'Это один из самых сильных страхов. Поэтому здесь никто не отвечает на этот вопрос, не видя договора.',
                ],
            ],
            'documents_title' => 'Что стоит прислать на проверку',
            'documents' => [
                'Кредитный договор и индивидуальные условия.',
                'Полис или заявление на подключение страховки.',
                'Чек, выписку или подтверждение оплаты премии.',
                'Сообщения банка или страховщика, если уже обращались.',
            ],
            'analysis_title' => 'Почему сначала нужно посмотреть договор',
            'analysis_description' => 'Вопрос почти никогда не решается одним словом “страховка”. Важно, как именно оформлено согласие, какой продукт подключён, кому ушли деньги и как связаны договор, полис и заявление.',
            'analysis_items' => [
                'Одинаковое название продукта не значит одинаковые условия.',
                'Один полис без заявления может ничего не объяснить.',
                'Поэтому сначала документы, потом честный разговор о перспективах и цене.',
            ],
            'signals' => [
                'где именно стоит согласие на страховку',
                'есть ли отдельное заявление или только общая подпись',
                'кому реально ушли деньги: банку, страховщику или партнёру',
                'связана ли страховка со ставкой по договору',
            ],
            'process' => [
                [
                    'label' => '01',
                    'title' => 'Вы присылаете документы',
                    'description' => 'Не обязательно писать длинную историю. Достаточно коротко объяснить, что это за кредит и что именно вызывает вопрос.',
                ],
                [
                    'label' => '02',
                    'title' => 'Я смотрю, как оформлена страховка',
                    'description' => 'Где согласие, какая сумма, кто получатель и о чём вообще говорят ваши бумаги.',
                ],
                [
                    'label' => '03',
                    'title' => 'Говорю по-человечески, что видно',
                    'description' => 'Если история слабая — не тяну время. Если рабочая — объясняю, что именно можно делать дальше.',
                ],
                [
                    'label' => '04',
                    'title' => 'Если есть смысл, готовим документы',
                    'description' => 'Под конкретный случай, а не просто ещё один “красивый документ” за деньги.',
                ],
            ],
            'trust' => [
                [
                    'title' => 'Поднимут ли ставку — смотрим по договору',
                    'description' => 'Не по слухам, не по комментариям и не по словам менеджера. Именно поэтому первый шаг здесь — документы.',
                ],
                [
                    'title' => 'Не испортится ли кредитная история — тоже вопрос к документам',
                    'description' => 'Проверка бумаг сама по себе ничего не портит. Но дальше уже важно действовать не вслепую.',
                ],
                [
                    'title' => 'Можно ли самому — иногда да',
                    'description' => 'Но большинство людей стопорятся раньше: не понимают, какой документ главный и что именно вообще было подключено.',
                ],
            ],
            'faq' => [
                [
                    'question' => 'Если прошло время после оформления кредита, уже поздно?',
                    'answer' => 'Не всегда. Но ответ зависит не от общего правила, а от ваших документов и того, как всё оформлено.',
                ],
                [
                    'question' => 'Если я сама подписала заявление, значит всё без шансов?',
                    'answer' => 'Не спешите с выводами. Смотреть нужно весь комплект документов, а не одну бумагу отдельно.',
                ],
                [
                    'question' => 'Если менеджер сказал, что без страховки кредит бы не одобрили, это значит, что ничего не сделать?',
                    'answer' => 'Это значит только то, что так вам сказали. Дальше нужно смотреть договор и связанные с ним документы.',
                ],
                [
                    'question' => 'Можно ли сначала просто проверить документы, а потом уже решать?',
                    'answer' => 'Да. Это как раз самый нормальный путь, если не хочется снова потерять деньги на эмоциях.',
                ],
            ],
            'final' => [
                'title' => 'Если по кредиту вас уже однажды продавили и вы сейчас никому не верите — начните не с оплаты, а с документов',
                'description' => 'Это самый спокойный способ понять, есть ли вообще смысл идти дальше. Без спектакля и без пустых слов.',
            ],
            'lead' => [
                'service_key' => 'credit_insurance',
                'submit' => 'Проверить документы',
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function mortgageInsurancePage(): array
    {
        return [
            'meta' => [
                'title' => 'Возврат страховки по ипотеке | HelpZaim',
                'description' => 'Разбор страховки по ипотеке: договор, полис, платежи и вся связка документов. Сначала смотрю бумаги, потом говорю, есть ли перспектива.',
                'canonical' => route('service.mortgage-insurance'),
            ],
            'hero' => [
                'eyebrow' => 'Страховка по ипотеке',
                'title' => 'Возврат страховки по ипотеке',
                'description' => 'По ипотеке суммы большие, а оформление почти всегда сложнее, чем кажется. Поэтому я начинаю не с обещаний, а с договора: смотрю, что именно подключили, кому ушли деньги и есть ли смысл вообще начинать.',
                'points' => [
                    'Сначала договор, полис и платежи',
                    'Потом честный ответ, есть ли перспектива',
                    'И только после этого — работа и цена',
                ],
            ],
            'situations_title' => 'Когда люди обычно начинают разбираться',
            'situations' => [
                [
                    'title' => 'Увидели реальную сумму страховки',
                    'description' => 'Пока ипотека оформлялась, всё шло быстро. Потом стало ясно, что речь идёт уже не о мелочи, а о большой сумме, с которой не хочется ошибиться.',
                ],
                [
                    'title' => 'Неясно, что реально было обязательным',
                    'description' => 'На словах могли сказать одно, а по документам всё выглядит иначе. Без разбора здесь очень легко поверить не той версии.',
                ],
                [
                    'title' => 'Страшно сделать себе хуже',
                    'description' => 'Самый частый страх — ставка, кредитная история и вообще отношения с банком. Поэтому по ипотеке лучше не действовать наугад.',
                ],
            ],
            'documents_title' => 'Какие документы лучше прислать сразу',
            'documents' => [
                'Ипотечный договор и индивидуальные условия.',
                'Страховой полис и заявление на подключение страхования, если оно есть.',
                'Квитанции, чеки, выписку или иное подтверждение оплаты.',
                'Переписку, ответы банка или страховщика, если вы уже пытались обращаться.',
            ],
            'analysis_title' => 'Почему сначала нужно посмотреть договор',
            'analysis_description' => 'По ипотеке дорого обходится любая самоуверенность. Здесь мало увидеть слово “страховка”. Важно понять, кто получатель денег, есть ли привязка к ставке и как это всё оформлено в связке документов.',
            'analysis_items' => [
                'У разных банков и страховщиков условия не одинаковые.',
                'Один полис без договора почти никогда не даёт полной картины.',
                'Поэтому по ипотеке сначала нужна перспектива, а не красивая речь.',
            ],
            'signals' => [
                'кто получатель денег: банк, страховая, брокер или партнёр',
                'где именно дано согласие: заявление, приложение, оферта, СМС-подпись',
                'есть ли связь со ставкой и как она описана в договоре',
                'можно ли спорить всю сумму или только часть после закрытия',
            ],
            'process' => [
                [
                    'label' => '01',
                    'title' => 'Вы присылаете комплект документов',
                    'description' => 'По ипотеке лучше не отправлять один файл на удачу. Чем полнее комплект, тем меньше догадок и лишних движений.',
                ],
                [
                    'label' => '02',
                    'title' => 'Я смотрю, что у вас реально оформлено',
                    'description' => 'Не по словам банка, а по тому, что написано в бумагах и подтверждено оплатой.',
                ],
                [
                    'label' => '03',
                    'title' => 'Объясняю перспективу',
                    'description' => 'Если по документам история рабочая, это видно. Если нет — тоже скажу прямо, без развода на лишние расходы.',
                ],
                [
                    'label' => '04',
                    'title' => 'Если смысл есть, готовим документы',
                    'description' => 'Под ваш случай, а не по схеме “всем одно и то же”.',
                ],
            ],
            'trust' => [
                [
                    'title' => 'Поднимут ли ставку — нельзя отвечать без договора',
                    'description' => 'Если кто-то делает это с порога, он говорит то, что вы хотите услышать. Я сначала смотрю документы.',
                ],
                [
                    'title' => 'Не испортится ли кредитная история — это тоже вопрос к бумагам',
                    'description' => 'Сама проверка документов ничего не портит. Но дальнейшие действия должны строиться не на страхе, а на том, что написано в договоре.',
                ],
                [
                    'title' => 'Можно ли самому — иногда да',
                    'description' => 'Но когда на кону большая сумма, люди чаще всего боятся не зря: ошибка может стоить слишком дорого.',
                ],
            ],
            'faq' => [
                [
                    'question' => 'Если сумма очень большая, это значит, что уже ничего не сделать?',
                    'answer' => 'Нет. Большая сумма сама по себе ничего не решает. Важно, как оформлены документы и что именно вы подписали.',
                ],
                [
                    'question' => 'Достаточно ли одного полиса?',
                    'answer' => 'Обычно нет. По ипотеке почти всегда нужно смотреть связку документов, а не один файл отдельно.',
                ],
                [
                    'question' => 'Если я боюсь трогать эту тему, чтобы не стало хуже, что делать?',
                    'answer' => 'Начать не с действий, а с проверки документов. Это самый спокойный и безопасный шаг.',
                ],
                [
                    'question' => 'Почему вы не пишете цену сразу?',
                    'answer' => 'Потому что по ипотеке два похожих на вид кейса могут оказаться совершенно разными по объёму и перспективе. Здесь нечестно ставить одну цену “для всех”.',
                ],
            ],
            'final' => [
                'title' => 'Когда на кону большая сумма, лучше один раз нормально проверить документы, чем потом жалеть, что не сделали этого вовремя',
                'description' => 'Если у вас уже есть ипотечный договор и полис, пришлите их на предварительную проверку. Дальше будет понятнее, есть ли рабочая перспектива.',
            ],
            'lead' => [
                'service_key' => 'mortgage_insurance',
                'submit' => 'Проверить ипотечные документы',
            ],
        ];
    }

    private function sanitizeServiceKey(mixed $value, array $allowed): ?string
    {
        if (! is_string($value)) {
            return null;
        }

        $normalized = trim($value);

        return in_array($normalized, $allowed, true) ? $normalized : null;
    }

    private function cleanText(mixed $value, int $maxLength): ?string
    {
        if (! is_string($value)) {
            return null;
        }

        $normalized = trim(preg_replace('/\s+/u', ' ', $value) ?? '');

        if ($normalized === '') {
            return null;
        }

        return mb_substr($normalized, 0, $maxLength);
    }
}
