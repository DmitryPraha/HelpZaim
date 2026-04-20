<?php

namespace Tests\Feature;

use App\Models\ContentArticle;
use App\Models\ContentCase;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

class AdminContentCrudTest extends TestCase
{
    use RefreshDatabase;

    public function test_first_admin_can_be_created(): void
    {
        config()->set('security.owner.admin_email', 'admin@example.com');

        $this->get('/admin/setup')
            ->assertOk();

        $this->post('/admin/setup', [
            'name' => 'Admin',
            'email' => 'admin@example.com',
            'password' => 'password123',
            'password_confirmation' => 'password123',
        ])->assertRedirect('/admin');

        $this->assertDatabaseHas('users', [
            'email' => 'admin@example.com',
            'role' => User::ROLE_ADMIN,
        ]);
    }

    public function test_admin_can_create_article_with_multiple_images(): void
    {
        $admin = User::query()->create([
            'name' => 'Admin',
            'email' => 'admin@example.com',
            'password' => 'password123',
            'role' => User::ROLE_ADMIN,
        ]);

        $response = $this->actingAs($admin)->post('/admin/articles', [
            'title' => 'Тестовая статья',
            'slug' => 'testovaya-statya',
            'category' => 'Разбор',
            'cluster_slug' => 'guides',
            'excerpt' => 'Короткое описание',
            'intro' => 'Вступление',
            'machine_date' => '2026-04-10',
            'is_published' => '1',
            'highlights' => ['Первый тезис'],
            'sections' => [
                ['title' => 'Секция', 'paragraphs' => "Первый абзац\n\nВторой абзац", 'list' => "Пункт 1\nПункт 2"],
            ],
            'faq' => [
                ['question' => 'Вопрос?', 'answer' => 'Ответ.'],
            ],
            'gallery_new' => [
                [
                    'file' => UploadedFile::fake()->image('proof-1.jpg'),
                    'company_name' => 'МКК Рейзор',
                    'refund_date' => '9 апреля 2026',
                    'caption' => 'Первый скрин',
                ],
                [
                    'file' => UploadedFile::fake()->image('proof-2.jpg'),
                    'company_name' => 'МКК Рейзор',
                    'refund_date' => '10 апреля 2026',
                    'caption' => 'Второй скрин',
                ],
            ],
        ]);

        $response->assertRedirect('/admin/articles/testovaya-statya/edit');

        $article = ContentArticle::query()->where('slug', 'testovaya-statya')->firstOrFail();

        $this->assertCount(2, $article->images);

        $this->get('/blog/testovaya-statya')
            ->assertOk()
            ->assertSee('Тестовая статья')
            ->assertSee('МКК Рейзор')
            ->assertSee('9 апреля 2026');
    }

    public function test_admin_can_create_case_with_multiple_images(): void
    {
        $admin = User::query()->create([
            'name' => 'Admin',
            'email' => 'admin@example.com',
            'password' => 'password123',
            'role' => User::ROLE_ADMIN,
        ]);

        $response = $this->actingAs($admin)->post('/admin/cases', [
            'title' => 'Кейс по возврату 6800',
            'slug' => 'kejs-po-vozvratu-6800',
            'company_brand' => 'МКК Рейзор',
            'company_type' => 'mfo',
            'product_type' => 'mfo',
            'marker' => 'ВитаМед',
            'situation' => 'Описание ситуации',
            'result' => 'Деньги вернули клиенту.',
            'amount_disputed' => '6800',
            'amount_refunded' => '6800',
            'timeline_days' => '1',
            'is_published' => '1',
            'what_we_did' => ['Подготовили претензию'],
            'gallery_new' => [
                [
                    'file' => UploadedFile::fake()->image('case-1.jpg'),
                    'company_name' => 'МКК Рейзор',
                    'refund_date' => '9 апреля 2026',
                    'caption' => 'Операция возврата',
                ],
                [
                    'file' => UploadedFile::fake()->image('case-2.jpg'),
                    'company_name' => 'МКК Рейзор',
                    'refund_date' => '9 апреля 2026',
                    'caption' => 'Ответ компании',
                ],
            ],
        ]);

        $response->assertRedirect('/admin/cases/kejs-po-vozvratu-6800/edit');

        $case = ContentCase::query()->where('slug', 'kejs-po-vozvratu-6800')->firstOrFail();

        $this->assertCount(2, $case->images);

        $this->get('/cases/kejs-po-vozvratu-6800')
            ->assertOk()
            ->assertSee('Кейс по возврату 6800')
            ->assertSee('МКК Рейзор')
            ->assertSee('9 апреля 2026');
    }

    public function test_admin_can_hide_existing_article_from_public_blog(): void
    {
        $admin = User::query()->create([
            'name' => 'Admin',
            'email' => 'admin@example.com',
            'password' => 'password123',
            'role' => User::ROLE_ADMIN,
        ]);

        $slug = 'kak-vernut-dengi-za-licenzionnyj-dogovor-s-ao-kit';

        $this->get('/blog/'.$slug)->assertOk();

        $this->actingAs($admin)
            ->delete('/admin/articles/'.$slug)
            ->assertRedirect('/admin/articles');

        $this->assertDatabaseHas('content_articles', [
            'slug' => $slug,
            'is_published' => 0,
        ]);

        $this->get('/blog/'.$slug)->assertNotFound();
    }

    public function test_admin_can_preview_unpublished_article_from_admin(): void
    {
        $admin = User::query()->create([
            'name' => 'Admin',
            'email' => 'admin@example.com',
            'password' => 'password123',
            'role' => User::ROLE_ADMIN,
        ]);

        ContentArticle::query()->create([
            'title' => 'Черновик статьи',
            'slug' => 'chernovik-stati',
            'category' => 'Разбор',
            'cluster_slug' => 'guides',
            'excerpt' => 'Черновик для предпросмотра',
            'intro' => 'Текст черновика',
            'machine_date' => '2026-04-10',
            'is_published' => false,
            'highlights' => ['Первый тезис'],
            'sections' => [
                ['title' => 'Секция', 'paragraphs' => ['Абзац'], 'list' => []],
            ],
        ]);

        $this->actingAs($admin)
            ->get('/admin/articles/chernovik-stati/preview')
            ->assertOk()
            ->assertSee('Предпросмотр')
            ->assertSee('Черновик статьи');

        $this->get('/blog/chernovik-stati')->assertNotFound();
    }

    public function test_admin_can_preview_unpublished_case_from_admin(): void
    {
        $admin = User::query()->create([
            'name' => 'Admin',
            'email' => 'admin@example.com',
            'password' => 'password123',
            'role' => User::ROLE_ADMIN,
        ]);

        ContentCase::query()->create([
            'title' => 'Черновик кейса',
            'slug' => 'chernovik-kejsa',
            'company_brand' => 'МКК Рейзор',
            'company_type' => 'mfo',
            'product_type' => 'mfo',
            'marker' => 'ВитаМед',
            'situation' => 'Ситуация для предпросмотра',
            'result' => 'Результат',
            'is_published' => false,
            'what_we_did' => ['Подготовили претензию'],
        ]);

        $this->actingAs($admin)
            ->get('/admin/cases/chernovik-kejsa/preview')
            ->assertOk()
            ->assertSee('Предпросмотр')
            ->assertSee('Черновик кейса');

        $this->get('/cases/chernovik-kejsa')->assertNotFound();
    }

    public function test_admin_can_reorder_article_images_when_mixing_existing_and_new_rows(): void
    {
        $admin = User::query()->create([
            'name' => 'Admin',
            'email' => 'admin@example.com',
            'password' => 'password123',
            'role' => User::ROLE_ADMIN,
        ]);

        $this->actingAs($admin)->post('/admin/articles', [
            'title' => 'Статья для сортировки',
            'slug' => 'statya-dlya-sortirovki',
            'category' => 'Разбор',
            'cluster_slug' => 'guides',
            'excerpt' => 'Описание',
            'intro' => 'Вступление',
            'machine_date' => '2026-04-10',
            'is_published' => '1',
            'sections' => [
                ['title' => 'Секция', 'paragraphs' => 'Абзац', 'list' => ''],
            ],
            'gallery_new' => [
                [
                    'file' => UploadedFile::fake()->image('proof-1.jpg'),
                    'caption' => 'Старый скрин',
                    'sort_order' => 0,
                ],
            ],
        ])->assertRedirect('/admin/articles/statya-dlya-sortirovki/edit');

        $article = ContentArticle::query()->where('slug', 'statya-dlya-sortirovki')->with('images')->firstOrFail();
        $existingPath = $article->images->firstOrFail()->image_path;

        $this->actingAs($admin)->patch('/admin/articles/statya-dlya-sortirovki', [
            'title' => 'Статья для сортировки',
            'category' => 'Разбор',
            'cluster_slug' => 'guides',
            'excerpt' => 'Описание',
            'intro' => 'Вступление',
            'machine_date' => '2026-04-10',
            'is_published' => '1',
            'sections' => [
                ['title' => 'Секция', 'paragraphs' => 'Абзац', 'list' => ''],
            ],
            'gallery_existing' => [
                [
                    'image_path' => $existingPath,
                    'caption' => 'Старый скрин',
                    'sort_order' => 1,
                ],
            ],
            'gallery_new' => [
                [
                    'file' => UploadedFile::fake()->image('proof-2.jpg'),
                    'caption' => 'Новый первый скрин',
                    'sort_order' => 0,
                ],
            ],
        ])->assertRedirect('/admin/articles/statya-dlya-sortirovki/edit');

        $article->refresh();
        $captions = $article->images()->orderBy('sort_order')->pluck('caption')->all();

        $this->assertSame(['Новый первый скрин', 'Старый скрин'], $captions);
    }

    public function test_admin_can_reorder_case_images_when_mixing_existing_and_new_rows(): void
    {
        $admin = User::query()->create([
            'name' => 'Admin',
            'email' => 'admin@example.com',
            'password' => 'password123',
            'role' => User::ROLE_ADMIN,
        ]);

        $this->actingAs($admin)->post('/admin/cases', [
            'title' => 'Кейс для сортировки',
            'slug' => 'kejs-dlya-sortirovki',
            'company_brand' => 'МКК Рейзор',
            'company_type' => 'mfo',
            'product_type' => 'mfo',
            'marker' => 'ВитаМед',
            'situation' => 'Описание ситуации',
            'result' => 'Результат',
            'amount_refunded' => '6800',
            'is_published' => '1',
            'what_we_did' => ['Подготовили претензию'],
            'gallery_new' => [
                [
                    'file' => UploadedFile::fake()->image('case-1.jpg'),
                    'caption' => 'Старый кейс-скрин',
                    'sort_order' => 0,
                ],
            ],
        ])->assertRedirect('/admin/cases/kejs-dlya-sortirovki/edit');

        $case = ContentCase::query()->where('slug', 'kejs-dlya-sortirovki')->with('images')->firstOrFail();
        $existingPath = $case->images->firstOrFail()->image_path;

        $this->actingAs($admin)->patch('/admin/cases/kejs-dlya-sortirovki', [
            'title' => 'Кейс для сортировки',
            'company_brand' => 'МКК Рейзор',
            'company_type' => 'mfo',
            'product_type' => 'mfo',
            'marker' => 'ВитаМед',
            'situation' => 'Описание ситуации',
            'result' => 'Результат',
            'amount_refunded' => '6800',
            'is_published' => '1',
            'what_we_did' => ['Подготовили претензию'],
            'gallery_existing' => [
                [
                    'image_path' => $existingPath,
                    'caption' => 'Старый кейс-скрин',
                    'sort_order' => 1,
                ],
            ],
            'gallery_new' => [
                [
                    'file' => UploadedFile::fake()->image('case-2.jpg'),
                    'caption' => 'Новый кейс-скрин',
                    'sort_order' => 0,
                ],
            ],
        ])->assertRedirect('/admin/cases/kejs-dlya-sortirovki/edit');

        $case->refresh();
        $captions = $case->images()->orderBy('sort_order')->pluck('caption')->all();

        $this->assertSame(['Новый кейс-скрин', 'Старый кейс-скрин'], $captions);
    }
}
