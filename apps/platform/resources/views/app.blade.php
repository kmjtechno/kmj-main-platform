<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale() === 'en' ? 'en_IN' : app()->getLocale()) }}" data-display-timezone="{{ config('app.presentation.timezone') }}" data-display-date-format="{{ config('app.presentation.date_pattern') }}" @class(['dark' => ($appearance ?? 'system') == 'dark'])>
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">

        @php
            $publicIndexableRoute = request()->routeIs(
                'home',
                'company',
                'capabilities',
                'projects',
                'products.*',
                'trust',
                // All legal/policy pages listed in the public sitemap must
                // follow the same explicit production indexing gate.
                'legal.*',
            );
            // Public-only source metadata: used on the initial document response
            // without spinning up a second Node/SSR process or querying secrets.
            $initialSeo = app(\App\Services\Seo\PublicInitialMetadata::class)
                ->forPage($page, (string) config('app.url'));
        @endphp
        @unless (config('app.public_indexing', false) && $publicIndexableRoute)
            <meta name="robots" content="noindex,nofollow">
        @endunless

        {{-- Inline script to detect system dark mode preference and apply it immediately --}}
        <script>
            (function() {
                const appearance = '{{ $appearance ?? "system" }}';

                if (appearance === 'system') {
                    const prefersDark = window.matchMedia('(prefers-color-scheme: dark)').matches;

                    if (prefersDark) {
                        document.documentElement.classList.add('dark');
                    }
                }
            })();
        </script>

        {{-- Inline style to set the HTML background color based on our theme in app.css --}}
        <style>
            html {
                background-color: oklch(1 0 0);
            }

            html.dark {
                background-color: oklch(0.145 0 0);
            }
        </style>

        <link rel="icon" href="/favicon-contrast-v1.svg" type="image/svg+xml" sizes="any">
        <link rel="apple-touch-icon" href="/apple-touch-icon.png">

        @fonts

        @viteReactRefresh
        @vite(['resources/css/app.css', 'resources/js/app.tsx', "resources/js/pages/{$page['component']}.tsx"])
        {{-- Fallback metadata is crawlable before React hydrates; PublicSeo owns
             subsequent Inertia navigation using the same canonical facts. --}}
        @if ($initialSeo)
            <meta name="description" content="{{ $initialSeo['description'] }}">
            <link rel="canonical" href="{{ $initialSeo['canonical'] }}">
            <meta property="og:title" content="{{ $initialSeo['title'] }}">
            <meta property="og:description" content="{{ $initialSeo['description'] }}">
            <meta property="og:type" content="{{ $initialSeo['type'] }}">
            <meta property="og:url" content="{{ $initialSeo['canonical'] }}">
            <meta property="og:image" content="{{ $initialSeo['image'] }}">
            <meta name="twitter:card" content="summary_large_image">
            <meta name="twitter:title" content="{{ $initialSeo['title'] }}">
            <meta name="twitter:description" content="{{ $initialSeo['description'] }}">
            <meta name="twitter:image" content="{{ $initialSeo['image'] }}">
            {{-- Pre-encoded with JSON_HEX_TAG and friends by the trusted service. --}}
            <script type="application/ld+json">{!! $initialSeo['json_ld'] !!}</script>
        @endif
        <x-inertia::head>
            <title>{{ $initialSeo['title'] ?? config('app.name', 'KMJ TECHNO') }}</title>
        </x-inertia::head>
            <link rel="manifest" href="/manifest.webmanifest">
        <meta name="theme-color" content="#0f172a">
    </head>
    <body class="font-sans antialiased">
        @if ($initialSeo && $initialSeo['fallback'])
            <noscript>
                <article>
                    <h1>{{ $initialSeo['fallback']['heading'] }}</h1>
                    @if ($initialSeo['fallback']['summary'] !== '')
                        <p>{{ $initialSeo['fallback']['summary'] }}</p>
                    @endif
                    @foreach ($initialSeo['fallback']['answers'] as $item)
                        <h2>{{ $item['question'] }}</h2>
                        <p>{{ $item['answer'] }}</p>
                    @endforeach
                    <ul>
                        @foreach ($initialSeo['fallback']['links'] as $link)
                            <li><a href="{{ $link['href'] }}">{{ $link['label'] }}</a> {{ $link['text'] }}</li>
                        @endforeach
                    </ul>
                </article>
            </noscript>
        @endif
        @if (($page['component'] ?? null) === 'operator-sales')
            {{-- Keep private briefs as JSON data even when a sender includes HTML. --}}
            <script data-page="app" type="application/json">{!! json_encode($page, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_THROW_ON_ERROR) !!}</script><div id="app"></div>
        @else
            <x-inertia::app />
        @endif
    </body>
</html>
