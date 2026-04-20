<?php

namespace Tests\Feature;

use App\Models\ContentPageLayout;
use App\Models\User;
use App\Services\ArticleCatalogService;
use App\Services\CaseCatalogService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminPageLayoutTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_can_update_blog_page_layout_and_public_blog_uses_it(): void
    {
        $admin = User::query()->create([
            'name' => 'Admin',
            'email' => 'admin@example.com',
            'password' => 'password123',
            'role' => User::ROLE_ADMIN,
        ]);

        $this->actingAs($admin)->patch('/admin/pages/blog', [
            'page_title' => 'Блог и разборы',
            'meta_title' => 'Мой блог | HelpZaim',
            'meta_description' => 'Кастомное описание блога для теста.',
            'blocks' => [
                [
                    'type' => 'topic_hubs',
                    'is_enabled' => '1',
                    'title' => 'SEO блок тест',
                    'description' => 'Описание SEO блока.',
                    'limit' => '2',
                    'width' => 'narrow',
                    'spacing' => 'xl',
                    'title_size' => 'sm',
                    'surface' => 'accent',
                    'align' => 'center',
                    'button_variant' => 'ghost',
                ],
                [
                    'type' => 'article_list',
                    'is_enabled' => '1',
                    'title' => 'Список тест',
                    'description' => 'Сейчас в списке материалов:',
                    'width' => 'full',
                    'spacing' => 'sm',
                    'title_size' => 'md',
                    'surface' => 'card',
                    'align' => 'left',
                    'button_variant' => 'secondary',
                ],
                [
                    'type' => 'hero',
                    'is_enabled' => '0',
                    'title' => 'Старый hero',
                    'description' => 'Скрытый hero',
                    'primary_label' => 'Проверить',
                    'primary_url' => '/check',
                    'width' => 'wide',
                    'spacing' => 'lg',
                    'title_size' => 'xl',
                    'surface' => 'glass',
                    'align' => 'left',
                    'button_variant' => 'primary',
                ],
                [
                    'type' => 'cluster_hubs',
                    'is_enabled' => '0',
                    'title' => 'Подборки по темам',
                    'description' => 'Этот блок скрыт',
                    'width' => 'wide',
                    'spacing' => 'md',
                    'title_size' => 'lg',
                    'surface' => 'plain',
                    'align' => 'left',
                    'button_variant' => 'secondary',
                ],
                [
                    'type' => 'featured_articles',
                    'is_enabled' => '0',
                    'title' => 'С чего начать',
                    'description' => 'Этот блок тоже скрыт',
                    'width' => 'wide',
                    'spacing' => 'md',
                    'title_size' => 'lg',
                    'surface' => 'card',
                    'align' => 'left',
                    'button_variant' => 'secondary',
                ],
            ],
        ])->assertRedirect('/admin/pages/blog/edit');

        $this->assertDatabaseHas('content_page_layouts', [
            'page_key' => 'blog',
            'page_title' => 'Блог и разборы',
            'meta_title' => 'Мой блог | HelpZaim',
        ]);

        $this->assertNotNull(ContentPageLayout::query()->where('page_key', 'blog')->first());

        $this->get('/blog')
            ->assertOk()
            ->assertSee('Мой блог | HelpZaim', false)
            ->assertSee('SEO блок тест')
            ->assertSee('Список тест')
            ->assertSeeInOrder(['SEO блок тест', 'Список тест'])
            ->assertSee('managed-page-block__container--narrow', false)
            ->assertSee('managed-page-block__shell--surface-accent', false)
            ->assertSee('managed-page-block__head--align-center', false)
            ->assertSee('managed-page-block__container--full', false)
            ->assertSee('managed-page-block__shell--surface-card', false)
            ->assertDontSee('Подборки по темам')
            ->assertDontSee('С чего начать')
            ->assertDontSee('Статьи, которые помогают сначала понять, а потом уже что-то делать');
    }

    public function test_admin_can_update_cases_and_check_page_layouts(): void
    {
        $admin = User::query()->create([
            'name' => 'Admin',
            'email' => 'admin2@example.com',
            'password' => 'password123',
            'role' => User::ROLE_ADMIN,
        ]);

        $this->actingAs($admin)->patch('/admin/pages/cases', [
            'page_title' => 'Кейсы и возвраты',
            'meta_title' => 'Кейсы | HelpZaim',
            'meta_description' => 'Кастомное описание кейсов.',
            'blocks' => [
                [
                    'type' => 'cases_catalog',
                    'is_enabled' => '1',
                    'title' => 'Каталог тест',
                    'description' => 'Кастомный каталог кейсов.',
                    'width' => 'narrow',
                    'spacing' => 'xl',
                    'title_size' => 'sm',
                    'surface' => 'accent',
                    'align' => 'center',
                    'button_variant' => 'ghost',
                ],
                [
                    'type' => 'cases_hero',
                    'is_enabled' => '0',
                    'title' => 'Скрытый hero кейсов',
                    'description' => 'Не должен показаться',
                    'width' => 'wide',
                    'spacing' => 'lg',
                    'title_size' => 'xl',
                    'surface' => 'glass',
                    'align' => 'center',
                    'button_variant' => 'primary',
                ],
            ],
        ])->assertRedirect('/admin/pages/cases/edit');

        $this->actingAs($admin)->patch('/admin/pages/check', [
            'page_title' => 'Проверка и загрузка',
            'meta_title' => 'Проверка | HelpZaim',
            'meta_description' => 'Кастомное описание проверки.',
            'blocks' => [
                [
                    'type' => 'check_final',
                    'is_enabled' => '1',
                    'title' => 'Финальный блок тест',
                    'description' => 'Можно начать с загрузки или теста.',
                    'primary_label' => 'Загрузить сейчас',
                    'primary_url' => '#upload-start',
                    'secondary_label' => 'Быстрый тест',
                    'secondary_url' => '#quick-test-start',
                    'width' => 'full',
                    'spacing' => 'sm',
                    'title_size' => 'md',
                    'surface' => 'card',
                    'align' => 'left',
                    'button_variant' => 'secondary',
                ],
                [
                    'type' => 'check_hero',
                    'is_enabled' => '0',
                    'title' => 'Скрытый hero проверки',
                    'description' => 'Не должен показаться',
                    'width' => 'wide',
                    'spacing' => 'lg',
                    'title_size' => 'xl',
                    'surface' => 'glass',
                    'align' => 'center',
                    'button_variant' => 'primary',
                ],
            ],
        ])->assertRedirect('/admin/pages/check/edit');

        $this->get('/cases')
            ->assertOk()
            ->assertSee('Кейсы | HelpZaim', false)
            ->assertSee('Каталог тест')
            ->assertSee('managed-page-block__container--narrow', false)
            ->assertSee('managed-page-block__shell--surface-accent', false)
            ->assertSee('managed-page-block__head--align-center', false)
            ->assertDontSee('Скрытый hero кейсов');

        $this->get('/check')
            ->assertOk()
            ->assertSee('Проверка | HelpZaim', false)
            ->assertSee('Финальный блок тест')
            ->assertSee('Загрузить сейчас')
            ->assertSee('managed-page-block__container--full', false)
            ->assertSee('managed-page-block__shell--surface-card', false)
            ->assertDontSee('Скрытый hero проверки');
    }

    public function test_admin_can_update_home_faq_and_contact_layouts(): void
    {
        $admin = User::query()->create([
            'name' => 'Admin',
            'email' => 'admin3@example.com',
            'password' => 'password123',
            'role' => User::ROLE_ADMIN,
        ]);

        $this->actingAs($admin)->patch('/admin/pages/home', [
            'page_title' => 'Главная тест',
            'meta_title' => 'Главная | HelpZaim',
            'meta_description' => 'Кастомное описание главной.',
            'blocks' => [
                [
                    'type' => 'home_final',
                    'is_enabled' => '1',
                    'title' => 'Финал главной тест',
                    'description' => 'Кастомный финальный блок.',
                    'primary_label' => 'Проверить сейчас',
                    'primary_url' => '/check',
                    'secondary_label' => 'Написать в TG',
                    'secondary_url' => '/contact',
                    'width' => 'full',
                    'spacing' => 'sm',
                    'title_size' => 'md',
                    'surface' => 'card',
                    'align' => 'left',
                    'button_variant' => 'secondary',
                ],
                [
                    'type' => 'home_hero',
                    'is_enabled' => '0',
                    'title' => 'Скрытый hero главной',
                    'description' => 'Не должен показаться',
                    'width' => 'wide',
                    'spacing' => 'lg',
                    'title_size' => 'xl',
                    'surface' => 'glass',
                    'align' => 'center',
                    'button_variant' => 'primary',
                ],
            ],
        ])->assertRedirect('/admin/pages/home/edit');

        $this->actingAs($admin)->patch('/admin/pages/faq', [
            'page_title' => 'FAQ тест',
            'meta_title' => 'FAQ | HelpZaim',
            'meta_description' => 'Кастомное описание FAQ.',
            'blocks' => [
                [
                    'type' => 'faq_final',
                    'is_enabled' => '1',
                    'title' => 'Финал FAQ тест',
                    'description' => 'Кастомный финальный блок FAQ.',
                    'primary_label' => 'Отправить вопрос',
                    'primary_url' => '/contact',
                    'secondary_label' => 'Читать блог',
                    'secondary_url' => '/blog',
                    'width' => 'narrow',
                    'spacing' => 'xl',
                    'title_size' => 'sm',
                    'surface' => 'accent',
                    'align' => 'center',
                    'button_variant' => 'ghost',
                ],
                [
                    'type' => 'faq_hero',
                    'is_enabled' => '0',
                    'title' => 'Скрытый hero faq',
                    'description' => 'Не должен показаться',
                    'width' => 'wide',
                    'spacing' => 'lg',
                    'title_size' => 'xl',
                    'surface' => 'glass',
                    'align' => 'left',
                    'button_variant' => 'primary',
                ],
            ],
        ])->assertRedirect('/admin/pages/faq/edit');

        $this->actingAs($admin)->patch('/admin/pages/contact', [
            'page_title' => 'Контакты тест',
            'meta_title' => 'Контакты | HelpZaim',
            'meta_description' => 'Кастомное описание контактов.',
            'blocks' => [
                [
                    'type' => 'contact_channels',
                    'is_enabled' => '1',
                    'title' => 'Каналы связи тест',
                    'description' => 'Кастомный блок каналов.',
                    'width' => 'regular',
                    'spacing' => 'lg',
                    'title_size' => 'lg',
                    'surface' => 'card',
                    'align' => 'left',
                    'button_variant' => 'secondary',
                ],
                [
                    'type' => 'contact_hero',
                    'is_enabled' => '0',
                    'title' => 'Скрытый hero контактов',
                    'description' => 'Не должен показаться',
                    'width' => 'wide',
                    'spacing' => 'lg',
                    'title_size' => 'xl',
                    'surface' => 'glass',
                    'align' => 'left',
                    'button_variant' => 'primary',
                ],
            ],
        ])->assertRedirect('/admin/pages/contact/edit');

        $this->get('/')
            ->assertOk()
            ->assertSee('Главная | HelpZaim', false)
            ->assertSee('Финал главной тест')
            ->assertSee('Проверить сейчас')
            ->assertSee('Написать в TG')
            ->assertDontSee('Скрытый hero главной');

        $this->get('/faq')
            ->assertOk()
            ->assertSee('FAQ | HelpZaim', false)
            ->assertSee('Финал FAQ тест')
            ->assertSee('managed-page-block__container--narrow', false)
            ->assertSee('managed-page-block__copy--align-center', false)
            ->assertDontSee('Скрытый hero faq');

        $this->get('/contact')
            ->assertOk()
            ->assertSee('Контакты | HelpZaim', false)
            ->assertSee('Каналы связи тест')
            ->assertSee('managed-page-block__shell--surface-card', false)
            ->assertDontSee('Скрытый hero контактов');
    }

    public function test_admin_can_choose_specific_articles_and_cases_for_home_blocks(): void
    {
        $admin = User::query()->create([
            'name' => 'Admin',
            'email' => 'admin4@example.com',
            'password' => 'password123',
            'role' => User::ROLE_ADMIN,
        ]);

        $articles = app(ArticleCatalogService::class);
        $cases = app(CaseCatalogService::class);

        $defaultArticle = $articles->homeFeatured()[0] ?? null;
        $customArticle = collect($articles->all())->first(
            static fn (array $article): bool => (string) ($article['slug'] ?? '') !== (string) ($defaultArticle['slug'] ?? '')
        );

        $defaultCase = $cases->featured(5)[0] ?? null;
        $customCase = collect($cases->all())->first(
            static fn (array $case): bool => (string) ($case['slug'] ?? '') !== (string) ($defaultCase['slug'] ?? '')
        );

        $this->assertIsArray($customArticle);
        $this->assertIsArray($customCase);

        $this->actingAs($admin)->patch('/admin/pages/home', [
            'page_title' => 'Главная тест',
            'meta_title' => 'Главная curated | HelpZaim',
            'meta_description' => 'Главная с ручной подборкой контента.',
            'blocks' => [
                [
                    'type' => 'home_cases',
                    'is_enabled' => '1',
                    'title' => 'Ручные кейсы',
                    'description' => 'Показываем только выбранный кейс.',
                    'selected_case_slugs' => [$customCase['slug']],
                    'width' => 'wide',
                    'spacing' => 'md',
                    'title_size' => 'lg',
                    'surface' => 'plain',
                    'align' => 'left',
                    'button_variant' => 'secondary',
                ],
                [
                    'type' => 'home_articles',
                    'is_enabled' => '1',
                    'title' => 'Ручные статьи',
                    'description' => 'Показываем только выбранную статью.',
                    'selected_article_slugs' => [$customArticle['slug']],
                    'width' => 'wide',
                    'spacing' => 'md',
                    'title_size' => 'lg',
                    'surface' => 'plain',
                    'align' => 'left',
                    'button_variant' => 'secondary',
                ],
            ],
        ])->assertRedirect('/admin/pages/home/edit');

        $response = $this->get('/');

        $response
            ->assertOk()
            ->assertSee('Главная curated | HelpZaim', false)
            ->assertSee('Ручные кейсы')
            ->assertSee('Ручные статьи')
            ->assertSee($customCase['title'])
            ->assertSee($customArticle['title']);

        $this->assertTrue(
            ! is_array($defaultCase) || (string) ($defaultCase['title'] ?? '') !== (string) ($customCase['title'] ?? '')
        );
        $this->assertTrue(
            ! is_array($defaultArticle) || (string) ($defaultArticle['title'] ?? '') !== (string) ($customArticle['title'] ?? '')
        );
    }
}
