<?php

namespace Tests\Unit;

use App\Services\ArticleCatalogService;
use Illuminate\Support\Facades\Config;
use Tests\TestCase;

class ArticleCatalogServiceTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Config::set('knowledge_articles.articles', [
            [
                'slug' => 'guide-docs',
                'category' => 'Разбор документов',
                'title' => 'Как проверять документы',
                'excerpt' => 'Гайд по разбору документов.',
                'updated_at' => '1 апреля 2026',
                'machine_date' => '2026-04-01',
                'read_time' => '4 минуты',
                'intro' => 'Тестовый гайд.',
                'highlights' => ['a', 'b', 'c'],
                'sections' => [],
            ],
        ]);

        Config::set('knowledge_articles_longtail.articles', [
            [
                'slug' => 'kak-vernut-pereplatu-v-mfo-turbozaim',
                'category' => 'МФО и переплата',
                'title' => 'Как вернуть переплату в МФО Турбозайм',
                'excerpt' => 'Тестовая MFO-страница.',
                'updated_at' => '2 апреля 2026',
                'machine_date' => '2026-04-02',
                'read_time' => '4 минуты',
                'intro' => 'Тест по Турбозайму.',
                'highlights' => ['a', 'b', 'c'],
                'sections' => [],
            ],
            [
                'slug' => 'kak-vernut-dengi-za-licenzionnyj-dogovor-s-ao-kit',
                'category' => 'Лицензионные договоры',
                'title' => 'Как вернуть деньги за лицензионный договор с АО «КИТ»',
                'excerpt' => 'Тестовая лицензия.',
                'updated_at' => '3 апреля 2026',
                'machine_date' => '2026-04-03',
                'read_time' => '4 минуты',
                'intro' => 'Тест по лицензии.',
                'highlights' => ['a', 'b', 'c'],
                'sections' => [],
            ],
            [
                'slug' => 'kak-vernut-dengi-za-strahovku-v-sberbanke-pri-kredite',
                'category' => 'Страховки и банки',
                'title' => 'Как вернуть деньги за страховку в Сбербанке при кредите',
                'excerpt' => 'Тестовая страховка.',
                'updated_at' => '4 апреля 2026',
                'machine_date' => '2026-04-04',
                'read_time' => '4 минуты',
                'intro' => 'Тест по страховке.',
                'highlights' => ['a', 'b', 'c'],
                'sections' => [],
            ],
        ]);
    }

    public function test_it_merges_and_clusters_articles(): void
    {
        $service = new ArticleCatalogService();
        $articles = $service->all();

        $this->assertCount(4, $articles);
        $this->assertSame('mfo', $articles[0]['cluster_slug']);
        $this->assertSame('licenses', $articles[1]['cluster_slug']);
        $this->assertSame('insurance', $articles[2]['cluster_slug']);
        $this->assertSame('guides', $articles[3]['cluster_slug']);
    }

    public function test_it_filters_by_cluster_and_exposes_counts(): void
    {
        $service = new ArticleCatalogService();

        $mfoArticles = $service->filter('mfo');
        $clusters = $service->clusters();

        $this->assertCount(1, $mfoArticles);
        $this->assertSame('kak-vernut-pereplatu-v-mfo-turbozaim', $mfoArticles[0]['slug']);
        $this->assertSame(4, collect($clusters)->firstWhere('slug', 'all')['count']);
        $this->assertSame(1, collect($clusters)->firstWhere('slug', 'mfo')['count']);
    }

    public function test_it_returns_featured_sets_from_known_slugs(): void
    {
        $service = new ArticleCatalogService();

        $homeFeatured = $service->homeFeatured();

        $this->assertNotEmpty($homeFeatured);
        $this->assertSame('kak-vernut-dengi-za-licenzionnyj-dogovor-s-ao-kit', $homeFeatured[0]['slug']);
    }

    public function test_it_builds_cluster_hub_pages(): void
    {
        $service = new ArticleCatalogService();

        $hub = $service->hubPage('mfo');
        $pages = $service->hubPages();

        $this->assertNotNull($hub);
        $this->assertSame('mfo', $hub['slug']);
        $this->assertSame('МФО и переплата', $hub['label']);
        $this->assertGreaterThan(0, $hub['count']);
        $this->assertNotEmpty($hub['featured_articles']);
        $this->assertNotEmpty($pages);
    }

    public function test_it_builds_topic_hubs_and_related_links(): void
    {
        $service = new ArticleCatalogService();

        $aoKitHub = $service->topicHub('ao-kit');
        $insuranceHub = $service->topicHub('bank-insurance');
        $article = $service->findBySlug('kak-vernut-dengi-za-licenzionnyj-dogovor-s-ao-kit');

        $this->assertNotNull($aoKitHub);
        $this->assertSame('ao-kit', $aoKitHub['slug']);
        $this->assertNotEmpty($aoKitHub['articles']);

        $this->assertNotNull($insuranceHub);
        $this->assertSame('bank-insurance', $insuranceHub['slug']);
        $this->assertNotEmpty($insuranceHub['articles']);

        $this->assertNotNull($article);
        $this->assertNotEmpty($service->topicHubsForArticle($article));
        $this->assertNotEmpty($service->relatedArticlesForArticle($article));
        $this->assertNotEmpty($service->relatedCaseSlugsForArticle($article));
    }
}
