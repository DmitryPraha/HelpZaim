<?php

namespace Tests\Unit;

use App\Services\CaseCatalogService;
use Illuminate\Support\Facades\Config;
use Tests\TestCase;

class CaseCatalogServiceTest extends TestCase
{
    private string $catalogPath;

    private string $markdownPath;

    protected function setUp(): void
    {
        parent::setUp();

        $this->catalogPath = sys_get_temp_dir().'/helpzaim_case_catalog_test.json';
        $this->markdownPath = sys_get_temp_dir().'/helpzaim_case_catalog_test.md';

        file_put_contents($this->catalogPath, json_encode([
            'meta' => [],
            'cases' => [
                [
                    'slug' => 'base-case',
                    'title' => 'Базовый кейс',
                    'product_type' => 'mfo',
                    'company_brand' => 'MoneyMan',
                    'amount_disputed' => 4990,
                    'amount_refunded' => 4990,
                    'timeline_days' => 10,
                    'situation' => 'Базовая история.',
                    'marker' => 'договор',
                    'what_we_did' => ['шаг'],
                    'result' => 'Вернули 4 990 ₽.',
                ],
                [
                    'slug' => 'aggregate-case',
                    'title' => 'Агрегированный кейс',
                    'product_type' => 'mortgage',
                    'company_brand' => 'Ипотека',
                    'amount_disputed' => 849933,
                    'amount_refunded' => 849933,
                    'timeline_days' => 11,
                    'marker' => 'приложение к договору',
                    'situation' => 'Большой кейс с несколькими возвратами.',
                    'what_we_did' => ['собрали все суммы'],
                    'result' => 'Вернули несколько сумм.',
                    'breakdown' => [
                        ['amount' => 789933.82, 'label' => 'основная страховка'],
                        ['amount' => 20000, 'label' => 'услуга'],
                        ['amount' => 20000, 'label' => 'услуга'],
                        ['amount' => 20000, 'label' => 'услуга'],
                    ],
                ],
            ],
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));

        file_put_contents($this->markdownPath, <<<'MD'
## 1. IMG_5744.PNG
**Путь к фото:** `/tmp/IMG_5744.PNG`

```text
По одному случаю получилось вернуть сразу несколько сумм 👇

+ 350 ₽
+ 6 150 ₽
+ 4 300 ₽
+ 350 ₽

Итого: 11 150 ₽
```

## 2. IMG_5795.jpg
**Путь к фото:** `/tmp/IMG_5795.jpg`

```text
Страховая вернула 4 500 ₽ после претензии 👇
```

## 3. IMG_5753.jpg
**Путь к фото:** `/tmp/IMG_5753.jpg`

```text
По договору вернули 789 933,82 ₽ 👇
```

## 4. IMG_5755.jpg
**Путь к фото:** `/tmp/IMG_5755.jpg`

```text
После претензии вернули 20 000 ₽ 👇
```

## 5. IMG_5756.JPG
**Путь к фото:** `/tmp/IMG_5756.JPG`

```text
По договору вернули 20 000 ₽ 👇
```

## 6. IMG_5757.jpg
**Путь к фото:** `/tmp/IMG_5757.jpg`

```text
Ещё одно поступление 20 000 ₽ 👇
```
MD);

        Config::set('case_catalog.path', $this->catalogPath);
        Config::set('case_catalog.supplemental_markdown_path', $this->markdownPath);
    }

    protected function tearDown(): void
    {
        @unlink($this->catalogPath);
        @unlink($this->markdownPath);

        parent::tearDown();
    }

    public function test_it_merges_supplemental_markdown_cases_into_catalog(): void
    {
        $service = new CaseCatalogService();
        $cases = $service->all();

        $this->assertCount(8, $cases);
        $this->assertSame('Базовый кейс', $cases[0]['title']);
        $this->assertSame('Агрегированный кейс', $cases[1]['title']);
        $this->assertSame('Возврат 11 150 ₽ по договору', $cases[2]['title']);
        $this->assertSame('По этой истории деньги вернулись несколькими отдельными поступлениями на 11 150 ₽.', $cases[2]['result']);
        $this->assertCount(4, $cases[2]['breakdown']);
        $this->assertSame('Возврат 4 500 ₽ по страховке', $cases[3]['title']);
        $this->assertSame('Разные кейсы', $cases[3]['company_brand']);
        $this->assertSame('Возврат 789 934 ₽ по договору', $cases[4]['title']);
    }

    public function test_it_falls_back_to_supplemental_gallery_using_breakdown_amounts(): void
    {
        $service = new CaseCatalogService();

        $case = $service->findBySlug('aggregate-case');

        $this->assertNotNull($case);
        $this->assertNotEmpty($case['gallery']);
        $this->assertSame('/images/blog/cases/IMG_5753.jpg', $case['gallery'][0]['image']);
        $this->assertCount(4, $case['gallery']);
        $this->assertSame('/images/blog/cases/IMG_5755.jpg', $case['gallery'][1]['image']);
        $this->assertSame('/images/blog/cases/IMG_5756.JPG', $case['gallery'][2]['image']);
        $this->assertSame('/images/blog/cases/IMG_5757.jpg', $case['gallery'][3]['image']);
    }
}
