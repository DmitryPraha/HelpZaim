<?php

namespace Tests\Unit;

use App\Services\MfoKnowledgeCatalogService;
use Illuminate\Support\Facades\Config;
use Tests\TestCase;

class MfoKnowledgeCatalogServiceTest extends TestCase
{
    private string $catalogPath;
    private string $seoArticlesPath;

    protected function setUp(): void
    {
        parent::setUp();

        $this->catalogPath = sys_get_temp_dir().'/helpzaim_mfo_catalog_test.json';
        $this->seoArticlesPath = sys_get_temp_dir().'/helpzaim_mfo_seo_articles_test.md';

        file_put_contents($this->catalogPath, json_encode([
            'meta' => [],
            'companies' => [
                [
                    'slug' => 'vebbankir',
                    'brand_name' => 'ВЭББАНКИР',
                    'legal_name' => 'ООО МФК «ВЭББАНКИР»',
                    'domain' => 'webbankir.ru',
                    'type' => 'МФО',
                    'official_urls' => ['https://webbankir.ru'],
                    'article_topics' => [],
                ],
                [
                    'slug' => 'smsfinance',
                    'brand_name' => 'СМСФИНАНС',
                    'legal_name' => 'ООО МКК «СМСФИНАНС»',
                    'domain' => 'vivus.ru',
                    'type' => 'МФО',
                    'official_urls' => ['https://vivus.ru'],
                    'article_topics' => [],
                ],
                [
                    'slug' => 'kapitalina',
                    'brand_name' => 'Капиталина',
                    'legal_name' => 'ООО МКК «Капиталина»',
                    'domain' => 'capitalina.ru',
                    'type' => 'МФО',
                    'official_urls' => ['https://capitalina.ru'],
                    'article_topics' => [],
                ],
                [
                    'slug' => 'cashmagnet',
                    'brand_name' => 'Cash Magnet',
                    'legal_name' => 'ООО МКК «Cash Magnet»',
                    'domain' => 'cashmagnit.ru',
                    'type' => 'МФО',
                    'official_urls' => ['https://cashmagnit.ru'],
                    'article_topics' => [],
                ],
                [
                    'slug' => 'dopoluckino',
                    'brand_name' => 'Дополучкино',
                    'legal_name' => 'ООО МКК «Дополучкино»',
                    'domain' => 'dopoluchkino.ru',
                    'type' => 'МФО',
                    'official_urls' => ['https://dopoluchkino.ru'],
                    'article_topics' => [],
                ],
                [
                    'slug' => 'srocnodengi',
                    'brand_name' => 'Срочноденьги',
                    'legal_name' => 'ООО МКК «Срочноденьги»',
                    'domain' => 'srochnodengi.ru',
                    'type' => 'МФО',
                    'official_urls' => ['https://srochnodengi.ru'],
                    'article_topics' => [],
                ],
            ],
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));

        Config::set('mfo_catalog.catalog_path', $this->catalogPath);
        file_put_contents($this->seoArticlesPath, <<<'MD'
## 1. Webbankir
**Домен:** `webbankir.com`
**Title:** Webbankir: можно ли вернуть деньги по займу
**H1:** Как вернуть деньги в Webbankir
**Meta description:** Узнайте, можно ли вернуть часть денег, услуги, страховку или переплату в Webbankir.

Если у вас был займ в Webbankir, сначала лучше спокойно проверить ситуацию.

Это помогает понять, есть ли шанс на возврат, без лишних догадок.

Пройти быстрый тест без загрузки договора: `@vozvrat_uslug_bot`
Если есть документы, выписка или чек — напишите мне: `@vozvratmfo`

---

## 2. Vivus
**Домен:** `vivus.ru`
**Title:** Vivus: как вернуть деньги по займу
**H1:** Как вернуть деньги в Vivus
**Meta description:** Узнайте, можно ли вернуть деньги, переплату, страховку или услуги в Vivus.

Если вы оформляли займ в Vivus, стоит проверить, можно ли вернуть часть денег.

Обычно в такой момент люди думают, что уже поздно и смысла разбираться нет.

Пройти быстрый тест без загрузки договора: `@vozvrat_uslug_bot`
Если есть документы, выписка или чек — напишите мне: `@vozvratmfo`
MD);
        Config::set('mfo_catalog.seo_articles.source_path', $this->seoArticlesPath);
    }

    protected function tearDown(): void
    {
        @unlink($this->catalogPath);
        @unlink($this->seoArticlesPath);

        parent::tearDown();
    }

    public function test_it_resolves_brand_alias_pages_and_public_slugs(): void
    {
        $service = new MfoKnowledgeCatalogService();

        $webbankir = $service->findBySlug('webbankir');
        $vivus = $service->findBySlug('vivus');
        $capitalina = $service->findBySlug('capitalina');
        $cashmagnit = $service->findBySlug('cashmagnit');
        $dopoluchkino = $service->findBySlug('dopoluchkino');
        $srochnodengi = $service->findBySlug('srochnodengi');

        $this->assertSame('webbankir', $webbankir['slug']);
        $this->assertSame('Как вернуть деньги в Webbankir', $webbankir['title']);

        $this->assertSame('vivus', $vivus['slug']);
        $this->assertSame('Как вернуть деньги в Vivus', $vivus['title']);

        $this->assertSame('capitalina', $capitalina['slug']);
        $this->assertSame('Как вернуть деньги в Capitalina', $capitalina['title']);

        $this->assertSame('cashmagnit', $cashmagnit['slug']);
        $this->assertSame('Как вернуть деньги в CashMagnit', $cashmagnit['title']);

        $this->assertSame('dopoluchkino', $dopoluchkino['slug']);
        $this->assertSame('Как вернуть деньги в Дополучкино', $dopoluchkino['title']);

        $this->assertSame('srochnodengi', $srochnodengi['slug']);
        $this->assertSame('Как вернуть деньги в Срочноденьги', $srochnodengi['title']);
    }

    public function test_it_exposes_only_true_extra_alias_pages_for_sitemap(): void
    {
        $service = new MfoKnowledgeCatalogService();

        $extraPages = $service->extraSeoAliasPages();
        $slugs = array_column($extraPages, 'slug');

        $this->assertContains('vivus', $slugs);
        $this->assertNotContains('webbankir', $slugs);
        $this->assertNotContains('capitalina', $slugs);
    }

    public function test_it_uses_markdown_seo_article_copy_for_generic_brand_pages(): void
    {
        $service = new MfoKnowledgeCatalogService();

        $webbankir = $service->findBySlug('webbankir');
        $vivus = $service->findBySlug('vivus');

        $this->assertSame('Webbankir: можно ли вернуть деньги по займу', $webbankir['seo_title']);
        $this->assertSame('Как вернуть деньги в Webbankir', $webbankir['title']);
        $this->assertSame('Узнайте, можно ли вернуть часть денег, услуги, страховку или переплату в Webbankir.', $webbankir['excerpt']);
        $this->assertSame('Если у вас был займ в Webbankir, сначала лучше спокойно проверить ситуацию.', $webbankir['intro']);
        $this->assertSame(['Это помогает понять, есть ли шанс на возврат, без лишних догадок.'], $webbankir['article_body_paragraphs']);
        $this->assertSame([], $webbankir['sections']);

        $this->assertSame('Vivus: как вернуть деньги по займу', $vivus['seo_title']);
        $this->assertSame('Как вернуть деньги в Vivus', $vivus['title']);
        $this->assertSame('Узнайте, можно ли вернуть деньги, переплату, страховку или услуги в Vivus.', $vivus['excerpt']);
        $this->assertStringContainsString('Vivus', $vivus['intro']);
        $this->assertNotEmpty($vivus['article_body_paragraphs']);
    }
}
