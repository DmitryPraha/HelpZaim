<?php

namespace App\Services;

use App\Models\ContentArticle;
use Illuminate\Support\Facades\Schema;

class ArticleCatalogService
{
    /**
     * @var list<array<string, mixed>>|null
     */
    private ?array $managedArticles = null;

    /**
     * @var list<string>|null
     */
    private ?array $managedHiddenSlugs = null;

    /**
     * @var array<string, string>
     */
    private const CLUSTERS = [
        'all' => 'Все статьи',
        'mfo' => 'МФО и переплата',
        'banks' => 'Банки и кредиты',
        'insurance' => 'Страховки',
        'licenses' => 'Лицензии и договоры',
        'certificates' => 'Сертификаты и пакеты',
        'auto' => 'Автокредит и услуги',
        'guides' => 'Разбор и документы',
    ];

    /**
     * @var array<string, array<string, string>>
     */
    private const HUB_META = [
        'mfo' => [
            'title' => 'МФО и переплата: как разбирать услуги, подписки и лишние списания',
            'description' => 'Собрали в одном месте статьи про переплату, подписки, страховки и дополнительные услуги в МФО. Здесь проще всего начинать, если у вас спор по займу и непонятным списаниям.',
            'intro' => 'Это подборка по МФО: переплата, сервисы, подписки, страховки и всё, что обычно прячется вокруг займа. Внутри собраны и брендовые страницы, и общие разборы, чтобы можно было быстро найти похожий сценарий.',
        ],
        'banks' => [
            'title' => 'Банки и кредиты: статьи про пакеты услуг, тарифы и платные опции',
            'description' => 'Здесь собраны разборы банковских пакетов, тарифов, платных опций и тех историй, где спорная сумма прячется рядом с кредитом.',
            'intro' => 'Эта подборка помогает быстро пройтись по банковым историям: платные пакеты, тарифы, защита платежа, выгодная ставка и другие продукты, которые идут рядом с кредитом.',
        ],
        'insurance' => [
            'title' => 'Страховки: как проверять полисы, страховые пакеты и отдельные страховые списания',
            'description' => 'Собрали статьи по кредитным и автокредитным страховкам, чтобы было проще понять, какие документы смотреть и где обычно прячется отдельная страховая сумма.',
            'intro' => 'Это подборка по страховым историям: здесь собраны связки банк + страховщик, а также общие принципы разбора страховых пакетов, когда рядом с полисом лежат ещё и дополнительные услуги.',
        ],
        'licenses' => [
            'title' => 'Лицензии и договоры: как проверять программный доступ и лицензионные документы',
            'description' => 'В этом разделе собраны статьи по лицензионным и сублицензионным договорам, программному доступу и цифровым сервисам, где особенно легко перепутать цену услуги с техническими полями.',
            'intro' => 'Это подборка по лицензионным договорам, доступам и программным сервисам. Здесь особенно важен аккуратный разбор, потому что в документах много кодов, номеров и технических цифр.',
        ],
        'certificates' => [
            'title' => 'Сертификаты и пакеты: как искать стоимость услуги в дополнительных документах',
            'description' => 'Здесь собраны статьи про сертификаты, карты помощи, сервисные пакеты и продукты, которые обычно лежат отдельно от основного договора.',
            'intro' => 'Подборка для сертификатов, сервисных пакетов и карт помощи. Такие документы часто выглядят второстепенно, но именно в них обычно лежит подтверждение платной услуги.',
        ],
        'auto' => [
            'title' => 'Автокредит и услуги: гарантии, помощь на дороге, пакеты защиты и допуслуги',
            'description' => 'Собрали в одном месте разборы по автокредитным допуслугам: гарантия, техпомощь, абонентские договоры, карты помощи и пакеты автосалонов.',
            'intro' => 'Это подборка по автокредитным допуслугам. Здесь особенно важно видеть весь комплект документов целиком, потому что в одном кейсе почти всегда несколько сервисных бумаг и много крупных сумм вокруг.',
        ],
        'guides' => [
            'title' => 'Разбор документов: как не перепутать сумму займа, услуги и возврата',
            'description' => 'Здесь собраны общие гайды по документам, периодам охлаждения, структуре сумм и логике проверки, когда сначала нужно понять саму ситуацию.',
            'intro' => 'Это подборка с базовыми гайдами: как читать документы, как отличать сумму займа от стоимости услуги и с чего вообще начинать проверку, если документы выглядят хаотично.',
        ],
    ];

    /**
     * @var array<string, array<string, mixed>>
     */
    private const TOPIC_HUBS = [
        'ao-kit' => [
            'title' => 'АО «КИТ»: лицензионные договоры, сублицензии и спорные суммы',
            'description' => 'Собрали в одном месте статьи по АО «КИТ», лицензионным договорам, программным сервисам и тем кейсам, где стоимость услуги легко перепутать с суммой займа или кредита.',
            'intro' => 'Эта подборка нужна для историй, где в документах фигурирует АО «КИТ» или похожий лицензионный пакет. Здесь собраны статьи по договору, сублицензии, цифровому доступу и тем продуктам, где спорная сумма лежит отдельно от основного обязательства.',
            'article_slugs' => [
                'kak-vernut-dengi-za-licenzionnyj-dogovor-s-ao-kit',
                'vozvrat-licenzionnogo-dogovora-ot-ao-kit',
                'kak-vernut-dengi-za-sublicenzionnyj-dogovor',
                'kak-vernut-dengi-za-licenziyu-na-programmnoe-obespechenie',
                'kak-vernut-dengi-za-cifromars',
                'kak-vernut-dengi-za-vitamed',
                'kak-vernut-dengi-za-chargeback-service',
            ],
            'case_slugs' => [
                'vozvrat-14-985-rub',
                'kredit-paket-uslug-29900',
                'posle-otkaza-24900',
            ],
        ],
        'eyus' => [
            'title' => 'ЕЮС, сертификаты и сервисные пакеты: что смотреть в дополнительных документах',
            'description' => 'Подборка по ЕЮС, сертификатам, сервисным пакетам и сопутствующим продуктам, которые часто идут отдельными файлами и теряются рядом с основным договором.',
            'intro' => 'Если в документах всплывают ЕЮС, сертификаты, пакеты или сервисные программы, их лучше разбирать не по одному файлу, а как единый комплект. В этой подборке собраны статьи по самым типовым сценариям.',
            'article_slugs' => [
                'kak-vernut-dengi-za-sertifikat-ot-ooo-eyus',
                'kak-vernut-dengi-za-sertifikat-multiservis-interaktiv',
                'kak-vernut-dengi-za-sertifikat-multiservis-vip',
                'kak-vernut-dengi-za-sertifikat-antivor',
                'kak-vernut-dengi-za-sertifikat-eqscoreplus',
                'kak-vernut-dengi-za-sertifikat-unisafe',
                'kak-vernut-dengi-za-yurist-24',
                'kak-vernut-dengi-za-garant-plyus',
            ],
            'case_slugs' => [
                'kredit-paket-uslug-29900',
                'vozvrat-2-800-rub-po-dopuslugam',
                'posle-otkaza-24900',
            ],
        ],
        'auto-addons' => [
            'title' => 'Автокредитные допуслуги: карты помощи, гарантии и сервисные пакеты',
            'description' => 'Отдельная подборка по автокредитным допуслугам: независимая гарантия, помощь на дороге, карты, сервисные программы и другие продукты, которые часто добавляют рядом с основным договором.',
            'intro' => 'Это точка входа по автокредитным допуслугам. Здесь собраны статьи про гарантии, пакеты помощи, сервисные карты и документы, где спорная сумма часто прячется не в самом кредите, а вокруг него.',
            'cluster' => 'auto',
            'case_slugs' => [
                'kredit-paket-uslug-29900',
                'vozvrat-14-985-rub',
                'posle-otkaza-24900',
            ],
        ],
        'bank-insurance' => [
            'title' => 'Страховки по банкам: кредитные и автокредитные страховые пакеты',
            'description' => 'Подборка по страховкам, которые идут рядом с кредитом: банк + страховщик, защита платежа, финансовая защита и отдельные страховые продукты, где важен аккуратный разбор суммы.',
            'intro' => 'Если спор идёт по страховке рядом с банком или автокредитом, удобнее начинать с этой подборки. Здесь собраны статьи по связкам банк + страховщик и по тем сценариям, где цена полиса легко смешивается с общей долговой суммой.',
            'cluster' => 'insurance',
            'case_slugs' => [
                'ipoteka-strahovka-820000-vernuli',
                'webbankir-zashita-3600',
                'vozvrat-3-150-rub-po-straxovke',
                'vozvrat-899-rub-po-straxovke',
            ],
        ],
    ];

    /**
     * @return array<int, array<string, mixed>>
     */
    public function all(): array
    {
        /** @var array<int, array<string, mixed>> $baseArticles */
        $baseArticles = config('knowledge_articles.articles', []);
        /** @var array<int, array<string, mixed>> $longtailArticles */
        $longtailArticles = config('knowledge_articles_longtail.articles', []);
        $catalog = [];

        foreach ($this->managedArticles() as $article) {
            $slug = (string) ($article['slug'] ?? '');

            if ($slug === '') {
                continue;
            }

            $catalog[$slug] = $this->normalize($article);
        }

        $hidden = array_fill_keys($this->managedHiddenSlugs(), true);

        foreach (array_merge($longtailArticles, $baseArticles) as $article) {
            $slug = (string) ($article['slug'] ?? '');

            if ($slug === '' || isset($catalog[$slug]) || isset($hidden[$slug])) {
                continue;
            }

            $catalog[$slug] = $this->normalize($article);
        }

        return array_values($catalog);
    }

    public function sanitizeCluster(?string $cluster): string
    {
        $cluster = is_string($cluster) ? trim($cluster) : '';

        return array_key_exists($cluster, self::CLUSTERS) ? $cluster : 'all';
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function filter(?string $cluster = null): array
    {
        $cluster = $this->sanitizeCluster($cluster);
        $articles = $this->all();

        if ($cluster === 'all') {
            return $articles;
        }

        return array_values(array_filter(
            $articles,
            static fn (array $article): bool => (string) ($article['cluster_slug'] ?? 'guides') === $cluster
        ));
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function featuredForCluster(?string $cluster = null, int $limit = 3): array
    {
        $cluster = $this->sanitizeCluster($cluster);

        if ($cluster === 'all') {
            return array_slice($this->homeFeatured(), 0, $limit);
        }

        return array_slice($this->filter($cluster), 0, $limit);
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function homeFeatured(): array
    {
        return $this->pickBySlugs([
            'kak-vernut-dengi-za-licenzionnyj-dogovor-s-ao-kit',
            'kak-vernut-dengi-za-sertifikat-ot-ooo-eyus',
            'kak-vernut-pereplatu-v-mfo-turbozaim',
            'garantii-strahovki-i-servisy-pri-avtokredite-kak-ih-proveryat',
        ]);
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function caseFeatured(): array
    {
        return $this->pickBySlugs([
            'kak-vernut-dengi-za-servisnuyu-programmu-pomoschi-na-doroge',
            'kak-vernut-dengi-za-nezavisimuyu-garantiyu-po-avtokreditu',
            'kak-vernut-dengi-za-kartu-avtolyubitel-v-vtb',
            'kak-vernut-dengi-za-dogovor-garantijnogo-obsluzhivaniya-karso',
        ]);
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function headerPopular(): array
    {
        return $this->pickBySlugs([
            'kak-vernut-dengi-za-licenzionnyj-dogovor-s-ao-kit',
            'kak-vernut-pereplatu-v-mfo-turbozaim',
        ]);
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function footerPopular(): array
    {
        return $this->pickBySlugs([
            'kak-vernut-dengi-za-licenzionnyj-dogovor-s-ao-kit',
            'kak-vernut-dengi-za-sertifikat-ot-ooo-eyus',
            'kak-vernut-pereplatu-v-mfo-turbozaim',
            'garantii-strahovki-i-servisy-pri-avtokredite-kak-ih-proveryat',
        ]);
    }

    /**
     * @return array<int, array{slug:string,label:string,count:int}>
     */
    public function clusters(): array
    {
        $counts = array_fill_keys(array_keys(self::CLUSTERS), 0);

        foreach ($this->all() as $article) {
            $cluster = (string) ($article['cluster_slug'] ?? 'guides');
            $counts[$cluster] = ($counts[$cluster] ?? 0) + 1;
            $counts['all']++;
        }

        $items = [];

        foreach (self::CLUSTERS as $slug => $label) {
            $items[] = [
                'slug' => $slug,
                'label' => $label,
                'count' => $counts[$slug] ?? 0,
            ];
        }

        return $items;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function hubPages(): array
    {
        $pages = [];

        foreach (array_keys(self::HUB_META) as $cluster) {
            $page = $this->hubPage($cluster);

            if ($page !== null) {
                $pages[] = $page;
            }
        }

        return $pages;
    }

    /**
     * @return array<string, mixed>|null
     */
    public function hubPage(string $cluster): ?array
    {
        $cluster = $this->sanitizeCluster($cluster);

        if ($cluster === 'all' || ! isset(self::HUB_META[$cluster])) {
            return null;
        }

        $articles = $this->filter($cluster);

        if ($articles === []) {
            return null;
        }

        $meta = self::HUB_META[$cluster];

        return [
            'slug' => $cluster,
            'label' => self::CLUSTERS[$cluster] ?? $cluster,
            'title' => $meta['title'],
            'description' => $meta['description'],
            'intro' => $meta['intro'],
            'count' => count($articles),
            'featured_articles' => $this->featuredForCluster($cluster, 4),
            'articles' => $articles,
        ];
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function topicHubs(): array
    {
        $pages = [];

        foreach (array_keys(self::TOPIC_HUBS) as $slug) {
            $page = $this->topicHub($slug);

            if ($page !== null) {
                $pages[] = $page;
            }
        }

        return $pages;
    }

    /**
     * @return array<string, mixed>|null
     */
    public function topicHub(string $slug): ?array
    {
        $slug = trim($slug);

        if ($slug === '' || ! isset(self::TOPIC_HUBS[$slug])) {
            return null;
        }

        $meta = self::TOPIC_HUBS[$slug];
        $articles = $this->articlesForTopicHub($meta);

        if ($articles === []) {
            return null;
        }

        return [
            'slug' => $slug,
            'title' => $meta['title'],
            'description' => $meta['description'],
            'intro' => $meta['intro'],
            'count' => count($articles),
            'articles' => $articles,
            'featured_articles' => array_slice($articles, 0, 4),
            'case_slugs' => array_values(array_unique($meta['case_slugs'] ?? [])),
        ];
    }

    /**
     * @param  array<string, mixed>  $article
     * @return array<int, array<string, mixed>>
     */
    public function topicHubsForArticle(array $article, int $limit = 2): array
    {
        $matches = [];

        foreach (array_keys(self::TOPIC_HUBS) as $slug) {
            if (! $this->articleMatchesTopicHub($article, $slug)) {
                continue;
            }

            $hub = $this->topicHub($slug);

            if ($hub !== null) {
                $matches[] = $hub;
            }
        }

        return array_slice($matches, 0, max(1, $limit));
    }

    /**
     * @param  array<string, mixed>  $article
     * @return array<int, array<string, mixed>>
     */
    public function relatedArticlesForArticle(array $article, int $limit = 3): array
    {
        $articleSlug = (string) ($article['slug'] ?? '');

        foreach ($this->topicHubsForArticle($article, 2) as $hub) {
            $related = array_values(array_filter(
                $hub['articles'],
                static fn (array $candidate): bool => (string) ($candidate['slug'] ?? '') !== $articleSlug
            ));

            if ($related !== []) {
                return array_slice($related, 0, max(1, $limit));
            }
        }

        $cluster = (string) ($article['cluster_slug'] ?? 'guides');
        $related = array_values(array_filter(
            $this->filter($cluster),
            static fn (array $candidate): bool => (string) ($candidate['slug'] ?? '') !== $articleSlug
        ));

        if ($related !== []) {
            return array_slice($related, 0, max(1, $limit));
        }

        $fallback = array_values(array_filter(
            $this->all(),
            static fn (array $candidate): bool => (string) ($candidate['slug'] ?? '') !== $articleSlug
        ));

        return array_slice($fallback, 0, max(1, $limit));
    }

    /**
     * @param  array<string, mixed>  $article
     * @return array<int, string>
     */
    public function relatedCaseSlugsForArticle(array $article, int $limit = 3): array
    {
        $caseSlugs = [];

        foreach (array_keys(self::TOPIC_HUBS) as $slug) {
            if ($this->articleMatchesTopicHub($article, $slug)) {
                $caseSlugs = array_merge($caseSlugs, self::TOPIC_HUBS[$slug]['case_slugs'] ?? []);
            }
        }

        if ($caseSlugs === []) {
            $caseSlugs = match ((string) ($article['cluster_slug'] ?? 'guides')) {
                'mfo' => ['moneyman-paket-zabota-4990', 'zaymer-dopusluga-7390', 'ekapusta-podpiska-1990'],
                'insurance' => ['ipoteka-strahovka-820000-vernuli', 'webbankir-zashita-3600', 'vozvrat-3-150-rub-po-straxovke'],
                'auto' => ['kredit-paket-uslug-29900', 'vozvrat-14-985-rub', 'posle-otkaza-24900'],
                'licenses', 'certificates' => ['vozvrat-14-985-rub', 'kredit-paket-uslug-29900', 'posle-otkaza-24900'],
                default => ['posle-otkaza-24900', 'kredit-paket-uslug-29900'],
            };
        }

        return array_slice(array_values(array_unique($caseSlugs)), 0, max(1, $limit));
    }

    /**
     * @return array<string, mixed>|null
     */
    public function findBySlug(string $slug): ?array
    {
        foreach ($this->all() as $article) {
            if ((string) ($article['slug'] ?? '') === $slug) {
                return $article;
            }
        }

        return null;
    }

    /**
     * @return array<string, mixed>|null
     */
    public function previewBySlug(string $slug): ?array
    {
        $slug = trim($slug);

        if ($slug === '') {
            return null;
        }

        if (Schema::hasTable('content_articles')) {
            $managed = ContentArticle::query()
                ->with('images')
                ->where('slug', $slug)
                ->first();

            if ($managed instanceof ContentArticle) {
                return $this->normalize($this->mapManagedArticle($managed));
            }
        }

        return $this->findBySlug($slug);
    }

    /**
     * @param  list<string>  $slugs
     * @return list<array<string, mixed>>
     */
    public function pickBySlugs(array $slugs, ?int $limit = null): array
    {
        $catalog = [];

        foreach ($this->all() as $article) {
            $slug = (string) ($article['slug'] ?? '');

            if ($slug === '' || isset($catalog[$slug])) {
                continue;
            }

            $catalog[$slug] = $article;
        }

        $picked = [];

        foreach ($slugs as $slug) {
            if (isset($catalog[$slug])) {
                $picked[] = $catalog[$slug];
            }
        }

        if ($limit !== null) {
            return array_slice($picked, 0, max(1, $limit));
        }

        return $picked;
    }

    /**
     * @param  array<string, mixed>  $article
     * @return array<string, mixed>
     */
    private function normalize(array $article): array
    {
        $cluster = $this->inferCluster($article);

        $article['cluster_slug'] = $cluster;
        $article['cluster_label'] = self::CLUSTERS[$cluster] ?? self::CLUSTERS['guides'];
        $article['format'] = $this->presentFormatLabel($article['format'] ?? null);

        return $article;
    }

    private function presentFormatLabel(mixed $format): ?string
    {
        $format = $this->stringOrNull($format);

        if ($format === null) {
            return null;
        }

        return match ($format) {
            'SEO-страница' => 'Статья по теме',
            default => $format,
        };
    }

    /**
     * @param  array<int, string>  $slugs
     * @return array<int, array<string, mixed>>
     */
    /**
     * @param  array<string, mixed>  $meta
     * @return array<int, array<string, mixed>>
     */
    private function articlesForTopicHub(array $meta): array
    {
        $articles = [];

        if (isset($meta['cluster']) && is_string($meta['cluster'])) {
            $articles = array_merge($articles, $this->filter($meta['cluster']));
        }

        if (isset($meta['article_slugs']) && is_array($meta['article_slugs'])) {
            $articles = array_merge($articles, $this->pickBySlugs($meta['article_slugs']));
        }

        $unique = [];

        foreach ($articles as $article) {
            $slug = (string) ($article['slug'] ?? '');

            if ($slug !== '') {
                $unique[$slug] = $article;
            }
        }

        return array_values($unique);
    }

    /**
     * @param  array<string, mixed>  $article
     */
    private function articleMatchesTopicHub(array $article, string $hubSlug): bool
    {
        $meta = self::TOPIC_HUBS[$hubSlug] ?? null;

        if (! is_array($meta)) {
            return false;
        }

        $articleSlug = (string) ($article['slug'] ?? '');

        if (in_array($articleSlug, $meta['article_slugs'] ?? [], true)) {
            return true;
        }

        return isset($meta['cluster']) && (string) ($article['cluster_slug'] ?? 'guides') === (string) $meta['cluster'];
    }

    /**
     * @param  array<string, mixed>  $article
     */
    private function inferCluster(array $article): string
    {
        $category = mb_strtolower((string) ($article['category'] ?? ''));
        $title = mb_strtolower((string) ($article['title'] ?? ''));
        $slug = strtolower((string) ($article['slug'] ?? ''));

        if (str_contains($category, 'мфо') || $this->containsOneOf($title.' '.$slug, [
            'turbozaim', 'екапуста', 'ekapusta', 'moneyman', 'займер', 'zaimer', 'webbankir',
            'credit7', 'oneclickmoney', 'smsfinance', 'smsфинанс', 'быстроденьги', 'luna',
            'триумвират', 'ruszaimservis', 'кангария', 'belkacredit', 'kviku', 'lime-zaim',
            'greenmoney', 'pay p.s.', 'платиза', 'reizor', 'займиго', 'кредиска', 'hurma credit',
            'cashmagnit',
        ])) {
            return 'mfo';
        }

        if (str_contains($category, 'автокредит')) {
            return 'auto';
        }

        if (str_contains($category, 'страхов')) {
            return 'insurance';
        }

        if (str_contains($category, 'лицензион')) {
            return 'licenses';
        }

        if (str_contains($category, 'сертификат')) {
            return 'certificates';
        }

        if (str_contains($category, 'банки')) {
            return 'banks';
        }

        if ($this->containsOneOf($title.' '.$slug, ['страховк', 'страхование жизнь', 'финансовая защита', 'защита платежа'])) {
            return 'insurance';
        }

        if ($this->containsOneOf($title.' '.$slug, ['лиценз', 'сублиценз', 'ao-kit', 'kit', 'программн'])) {
            return 'licenses';
        }

        if ($this->containsOneOf($title.' '.$slug, ['сертификат', 'пакет', 'multiservice', 'eyus', 'еюс', 'fix xl', 'паритет'])) {
            return 'certificates';
        }

        if ($this->containsOneOf($title.' '.$slug, ['банк', 'совкомбанк', 'альфа-банк', 'почта банк', 'сбербанк', 'втб'])) {
            return 'banks';
        }

        return 'guides';
    }

    /**
     * @param  array<int, string>  $needles
     */
    private function containsOneOf(string $haystack, array $needles): bool
    {
        foreach ($needles as $needle) {
            if ($needle !== '' && str_contains($haystack, mb_strtolower($needle))) {
                return true;
            }
        }

        return false;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function managedArticles(): array
    {
        if ($this->managedArticles !== null) {
            return $this->managedArticles;
        }

        if (! Schema::hasTable('content_articles')) {
            return $this->managedArticles = [];
        }

        return $this->managedArticles = ContentArticle::query()
            ->where('is_published', true)
            ->with('images')
            ->orderByDesc('machine_date')
            ->orderBy('sort_order')
            ->orderByDesc('updated_at')
            ->get()
            ->map(fn (ContentArticle $article): array => $this->mapManagedArticle($article))
            ->all();
    }

    /**
     * @return list<string>
     */
    private function managedHiddenSlugs(): array
    {
        if ($this->managedHiddenSlugs !== null) {
            return $this->managedHiddenSlugs;
        }

        if (! Schema::hasTable('content_articles')) {
            return $this->managedHiddenSlugs = [];
        }

        return $this->managedHiddenSlugs = ContentArticle::query()
            ->where('is_published', false)
            ->pluck('slug')
            ->filter(fn (mixed $slug): bool => is_string($slug) && trim($slug) !== '')
            ->values()
            ->all();
    }

    /**
     * @return array<string, mixed>
     */
    private function mapManagedArticle(ContentArticle $article): array
    {
        $machineDate = $article->machine_date?->format('Y-m-d') ?? $article->updated_at?->format('Y-m-d') ?? now()->format('Y-m-d');
        $proofGallery = [];

        foreach ($article->images as $image) {
            $proofGallery[] = [
                'image' => (string) $image->image_path,
                'alt' => trim((string) ($image->alt ?: $image->caption ?: $article->title)),
                'eyebrow' => $this->stringOrNull($image->eyebrow),
                'caption' => $this->stringOrNull($image->caption),
                'company_name' => $this->stringOrNull($image->company_name),
                'refund_date' => $this->stringOrNull($image->refund_date),
            ];
        }

        return [
            'slug' => $article->slug,
            'title' => $article->title,
            'excerpt' => trim((string) ($article->excerpt ?? '')),
            'intro' => trim((string) ($article->intro ?? '')),
            'category' => trim((string) ($article->category ?? 'Разбор')),
            'format' => $this->stringOrNull($article->format),
            'machine_date' => $machineDate,
            'updated_at' => $this->humanDate($machineDate),
            'read_time' => trim((string) ($article->read_time ?: $this->estimateReadTime($article))),
            'cluster_slug' => $this->sanitizeCluster($article->cluster_slug),
            'highlights' => $this->stringList($article->highlights),
            'sections' => $this->normalizeSections($article->sections),
            'faq' => $this->normalizeFaq($article->faq),
            'case_snapshot' => $this->normalizeCaseSnapshot($article->case_snapshot),
            'proof_gallery_heading' => $this->stringOrNull($article->proof_gallery_heading),
            'proof_gallery' => $proofGallery,
        ];
    }

    private function humanDate(string $isoDate): string
    {
        $months = [
            '01' => 'января',
            '02' => 'февраля',
            '03' => 'марта',
            '04' => 'апреля',
            '05' => 'мая',
            '06' => 'июня',
            '07' => 'июля',
            '08' => 'августа',
            '09' => 'сентября',
            '10' => 'октября',
            '11' => 'ноября',
            '12' => 'декабря',
        ];

        [$year, $month, $day] = explode('-', $isoDate);

        return ((int) $day).' '.($months[$month] ?? $month).' '.$year;
    }

    private function estimateReadTime(ContentArticle $article): string
    {
        $parts = [
            $article->title,
            $article->excerpt,
            $article->intro,
            implode(' ', $this->stringList($article->highlights)),
        ];

        foreach ($this->normalizeSections($article->sections) as $section) {
            $parts[] = (string) ($section['title'] ?? '');
            $parts[] = implode(' ', array_map('strval', $section['paragraphs'] ?? []));
            $parts[] = implode(' ', array_map('strval', $section['list'] ?? []));
        }

        $text = trim(implode(' ', array_filter($parts, static fn (?string $value): bool => is_string($value) && trim($value) !== '')));
        $wordCount = preg_match_all('/[\p{L}\p{N}]+/u', $text);
        $minutes = max(3, (int) ceil($wordCount / 180));

        return $minutes.' '.match (true) {
            $minutes % 10 === 1 && $minutes % 100 !== 11 => 'минута',
            in_array($minutes % 10, [2, 3, 4], true) && ! in_array($minutes % 100, [12, 13, 14], true) => 'минуты',
            default => 'минут',
        };
    }

    /**
     * @param  mixed  $value
     * @return list<string>
     */
    private function stringList(mixed $value): array
    {
        if (! is_array($value)) {
            return [];
        }

        return array_values(array_filter(array_map(
            fn (mixed $item): ?string => is_scalar($item) ? trim((string) $item) : null,
            $value
        ), static fn (?string $item): bool => $item !== null && $item !== ''));
    }

    /**
     * @param  mixed  $value
     * @return list<array<string, mixed>>
     */
    private function normalizeSections(mixed $value): array
    {
        if (! is_array($value)) {
            return [];
        }

        $sections = [];

        foreach ($value as $section) {
            if (! is_array($section)) {
                continue;
            }

            $title = trim((string) ($section['title'] ?? ''));
            $paragraphs = $this->stringList($section['paragraphs'] ?? []);
            $list = $this->stringList($section['list'] ?? []);

            if ($title === '' && $paragraphs === [] && $list === []) {
                continue;
            }

            $sections[] = [
                'title' => $title,
                'paragraphs' => $paragraphs,
                'list' => $list,
            ];
        }

        return $sections;
    }

    /**
     * @param  mixed  $value
     * @return list<array<string, string>>
     */
    private function normalizeFaq(mixed $value): array
    {
        if (! is_array($value)) {
            return [];
        }

        $faq = [];

        foreach ($value as $item) {
            if (! is_array($item)) {
                continue;
            }

            $question = trim((string) ($item['question'] ?? ''));
            $answer = trim((string) ($item['answer'] ?? ''));

            if ($question === '' || $answer === '') {
                continue;
            }

            $faq[] = [
                'question' => $question,
                'answer' => $answer,
            ];
        }

        return $faq;
    }

    /**
     * @param  mixed  $value
     * @return array<string, mixed>|null
     */
    private function normalizeCaseSnapshot(mixed $value): ?array
    {
        if (! is_array($value)) {
            return null;
        }

        $title = trim((string) ($value['title'] ?? ''));
        $eyebrow = trim((string) ($value['eyebrow'] ?? ''));
        $items = $this->stringList($value['items'] ?? []);

        if ($title === '' && $eyebrow === '' && $items === []) {
            return null;
        }

        return [
            'title' => $title,
            'eyebrow' => $eyebrow,
            'items' => $items,
        ];
    }

    private function stringOrNull(mixed $value): ?string
    {
        if (! is_scalar($value)) {
            return null;
        }

        $value = trim((string) $value);

        return $value !== '' ? $value : null;
    }
}
