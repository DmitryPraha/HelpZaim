@foreach ($articles as $article)
    <article class="simple-article-card">
        <div class="editorial-meta">
            <span>{{ $article['cluster_label'] }}</span>
            <span>{{ $article['updated_at'] }}</span>
        </div>

        <h3>
            <a href="{{ route('blog.show', ['slug' => $article['slug']]) }}" class="ring-focus simple-case-link">
                {{ $article['title'] }}
            </a>
        </h3>

        <p>{{ $article['excerpt'] }}</p>

        <a href="{{ route('blog.show', ['slug' => $article['slug']]) }}" class="ring-focus simple-case-cta-link">Читать статью</a>
    </article>
@endforeach
