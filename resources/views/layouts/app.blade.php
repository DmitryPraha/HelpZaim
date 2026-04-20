<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="h-full scroll-smooth">
<head>
    @php
        $pageTitle = trim($__env->yieldContent('title', trans('home.meta.title', [], 'ru')));
        $pageDescription = trim($__env->yieldContent('description', trans('home.meta.description', [], 'ru')));
        $pageRobots = trim($__env->yieldContent('robots', 'index,follow,max-image-preview:large'));
        $pageCanonical = trim($__env->yieldContent('canonical', url()->current()));
        $pageOgType = trim($__env->yieldContent('og_type', 'website'));
    @endphp
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $pageTitle }}</title>
    <meta name="description" content="{{ $pageDescription }}">
    <meta name="robots" content="{{ $pageRobots }}">
    <link rel="canonical" href="{{ $pageCanonical }}">
    <meta property="og:title" content="{{ $pageTitle }}">
    <meta property="og:description" content="{{ $pageDescription }}">
    <meta property="og:type" content="{{ $pageOgType }}">
    <meta property="og:url" content="{{ $pageCanonical }}">
    <meta property="og:site_name" content="{{ config('app.name', 'HelpZaim') }}">
    <meta name="twitter:card" content="summary_large_image">
    <meta name="twitter:title" content="{{ $pageTitle }}">
    <meta name="twitter:description" content="{{ $pageDescription }}">
    @stack('head')
    @php
        $viteEntries = ['resources/css/app.css', 'resources/js/app.js'];
        $hotFilePath = public_path('hot');
        $useViteHmr = false;

        if (is_file($hotFilePath)) {
            $hotUrl = trim((string) file_get_contents($hotFilePath));
            $parsedHotUrl = $hotUrl !== '' ? parse_url($hotUrl) : false;

            if (is_array($parsedHotUrl)) {
                $hotHost = $parsedHotUrl['host'] ?? null;
                $hotScheme = (string) ($parsedHotUrl['scheme'] ?? 'http');
                $hotPort = isset($parsedHotUrl['port'])
                    ? (int) $parsedHotUrl['port']
                    : ($hotScheme === 'https' ? 443 : 80);

                if (is_string($hotHost) && $hotHost !== '' && $hotPort > 0) {
                    $hotSocket = @fsockopen($hotHost, $hotPort, $errno, $errstr, 0.2);

                    if (is_resource($hotSocket)) {
                        fclose($hotSocket);
                        $useViteHmr = true;
                    }
                }
            }
        }

        $manifestCssFiles = [];
        $manifestJsFiles = [];

        if (! $useViteHmr) {
            $manifestPath = public_path('build/manifest.json');
            $manifest = is_file($manifestPath)
                ? json_decode((string) file_get_contents($manifestPath), true)
                : [];

            if (is_array($manifest)) {
                foreach ($viteEntries as $entry) {
                    $entryManifest = $manifest[$entry] ?? null;

                    if (! is_array($entryManifest)) {
                        continue;
                    }

                    $file = $entryManifest['file'] ?? null;
                    if (is_string($file) && $file !== '') {
                        if (str_ends_with($file, '.css')) {
                            $manifestCssFiles[] = $file;
                        } elseif (str_ends_with($file, '.js') || str_ends_with($file, '.mjs')) {
                            $manifestJsFiles[] = $file;
                        }
                    }

                    foreach (($entryManifest['css'] ?? []) as $cssFile) {
                        if (is_string($cssFile) && $cssFile !== '') {
                            $manifestCssFiles[] = $cssFile;
                        }
                    }
                }
            }
        }

        if (! $useViteHmr && $manifestCssFiles === [] && $manifestJsFiles === []) {
            $cssCandidates = glob(public_path('build/assets/app-*.css')) ?: [];
            $jsCandidates = glob(public_path('build/assets/app-*.js')) ?: [];

            usort($cssCandidates, static fn (string $left, string $right): int => (@filemtime($right) ?: 0) <=> (@filemtime($left) ?: 0));
            usort($jsCandidates, static fn (string $left, string $right): int => (@filemtime($right) ?: 0) <=> (@filemtime($left) ?: 0));

            if (isset($cssCandidates[0]) && is_string($cssCandidates[0])) {
                $manifestCssFiles[] = 'assets/'.basename($cssCandidates[0]);
            }

            if (isset($jsCandidates[0]) && is_string($jsCandidates[0])) {
                $manifestJsFiles[] = 'assets/'.basename($jsCandidates[0]);
            }
        }

        $manifestCssFiles = array_values(array_unique($manifestCssFiles));
        $manifestJsFiles = array_values(array_unique($manifestJsFiles));
    @endphp

    @if ($useViteHmr)
        @vite($viteEntries)
    @else
        @foreach ($manifestCssFiles as $cssFile)
            <link rel="stylesheet" href="{{ '/build/'.ltrim($cssFile, '/') }}">
        @endforeach

        @foreach ($manifestJsFiles as $jsFile)
            <script type="module" src="{{ '/build/'.ltrim($jsFile, '/') }}"></script>
        @endforeach
    @endif

    @stack('structured-data')
</head>
<body class="min-h-full bg-canvas text-ink antialiased @yield('body_class')">
    <a
        href="#main-content"
        class="sr-only ring-focus fixed left-4 top-4 z-[100] rounded-full bg-white px-4 py-2 text-sm font-medium text-ink focus:not-sr-only"
    >
        {{ trans('home.skip_link', [], 'ru') }}
    </a>

    <div class="site-frame relative min-h-screen overflow-x-clip">
        <x-header />

        <main id="main-content">
            @yield('content')
        </main>

        <x-footer />
    </div>

    @stack('scripts')
</body>
</html>
