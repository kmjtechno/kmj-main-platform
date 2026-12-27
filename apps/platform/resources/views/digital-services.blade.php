@php
    $origin = rtrim((string) config('app.url'), '/');
    $canonical = $origin.'/digital-services';
    $socialImage = $origin.'/assets/brand/kmj-logo-horizontal.webp';
    $organization = [
        '@type' => 'Organization',
        '@id' => $origin.'/#organization',
        'name' => 'KMJ TECHNO',
        'url' => $origin.'/',
    ];
    $serviceItems = [];
    $position = 1;
    foreach ($services as $service) {
        $serviceItems[] = [
            '@type' => 'ListItem',
            'position' => $position++,
            'item' => [
                '@type' => 'Service',
                'name' => $service['label'],
                'serviceType' => $service['label'],
                'description' => $service['scope'],
                'url' => $canonical.'#services',
                'provider' => $organization,
            ],
        ];
    }
    $jsonLd = json_encode(
        [
            [
                '@context' => 'https://schema.org',
                '@type' => 'WebPage',
                '@id' => $canonical.'#webpage',
                'name' => 'Technical SEO, search visibility and lead automation | KMJ TECHNO',
                'description' => 'Check your sitemap for free. Request a five-page search audit, technical SEO fixes or an enquiry workflow for your CRM. Delivered remotely by KMJ TECHNO.',
                'url' => $canonical,
                'isPartOf' => [
                    '@type' => 'WebSite',
                    'name' => 'KMJ TECHNO',
                    'url' => $origin.'/',
                ],
                'publisher' => $organization,
            ],
            [
                '@context' => 'https://schema.org',
                '@type' => 'ItemList',
                'name' => 'KMJ TECHNO remote digital services',
                'itemListElement' => $serviceItems,
            ],
            [
                '@context' => 'https://schema.org',
                '@type' => 'BreadcrumbList',
                'itemListElement' => [
                    [
                        '@type' => 'ListItem',
                        'position' => 1,
                        'name' => 'Home',
                        'item' => $origin.'/',
                    ],
                    [
                        '@type' => 'ListItem',
                        'position' => 2,
                        'name' => 'Digital services',
                        'item' => $canonical,
                    ],
                ],
            ],
        ],
        JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT
            | JSON_INVALID_UTF8_SUBSTITUTE | JSON_UNESCAPED_SLASHES,
    );
@endphp
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <link rel="icon" href="/favicon.svg" type="image/svg+xml">
    <link rel="apple-touch-icon" href="/apple-touch-icon.png">
    <meta property="og:type" content="website">
    <meta property="og:title" content="Search visibility and lead automation | KMJ TECHNO">
    <meta property="og:description" content="Compare your sitemap free, then request a five-page review or a scoped implementation.">
    <meta property="og:url" content="{{ $canonical }}">
    <meta property="og:image" content="{{ $socialImage }}">
    <meta name="twitter:card" content="summary_large_image">
    <meta name="twitter:title" content="Search visibility and lead automation | KMJ TECHNO">
    <meta name="twitter:description" content="Compare your sitemap free, then request a five-page review or a scoped implementation.">
    <meta name="twitter:image" content="{{ $socialImage }}">
    <title>Technical SEO, search visibility and lead automation | KMJ TECHNO</title>
    <meta name="description" content="Check your sitemap for free. Request a five-page search audit, technical SEO fixes or an enquiry workflow for your CRM. Delivered remotely by KMJ TECHNO.">
    <link rel="canonical" href="{{ $canonical }}">
    @unless (config('app.public_indexing', false))
        <meta name="robots" content="noindex,nofollow">
    @endunless
    @if (is_string($jsonLd))
        <script type="application/ld+json">{!! $jsonLd !!}</script>
    @endif
    @vite('resources/css/app.css')
    <script type="module" src="/kmj-sitemap.js"></script>
</head>
<body class="min-h-screen bg-[#0b0b0d] text-white antialiased">
    <header class="border-b border-white/15">
        <nav aria-label="Main" class="mx-auto flex max-w-6xl flex-wrap items-center justify-between gap-5 px-5 py-6">
            <a class="text-xl font-black" href="/">KMJ <span class="text-[#ff4055]">TECHNO</span></a>
            <div class="flex flex-wrap gap-5 text-sm font-bold"><a href="/products">Products</a><a href="#services">Services</a><a href="#checker">Free tool</a></div>
        </nav>
    </header>
    <main class="mx-auto max-w-6xl px-5">
        <section class="py-14 md:py-20">
            <p class="text-xs font-bold uppercase tracking-widest text-[#ff7181]">Remote delivery · Agencies and software teams</p>
            <h1 class="mt-5 max-w-4xl text-4xl leading-tight font-bold tracking-tight md:text-6xl">Can search engines find the pages that sell your software?</h1>
            <p class="mt-6 max-w-2xl text-lg leading-8 text-zinc-300">Start with five public pages. We show what a crawler can see, where the links lead and how to verify each fix. No admin login needed for the initial review.</p>
            <div class="mt-8 flex flex-wrap gap-4">
                <a class="rounded-lg bg-[#c11230] px-6 py-4 font-bold hover:bg-[#ab0b23]" href="{{ route('sales.create', ['intent' => 'search_review', 'source' => $source]) }}">Request a five-page audit</a>
                <a class="rounded-lg border border-white/30 px-6 py-4 font-bold" href="#checker">Check your sitemap free ↓</a>
            </div>
        </section>
        <section id="services" class="border-t border-white/15 py-10">
            <h2 class="text-3xl font-bold">Choose a project</h2>
            <p class="mt-3 max-w-3xl text-zinc-300">We confirm fit, timing, country eligibility and a written quote before starting. An enquiry creates no order or subscription.</p>
            <div class="mt-7 grid gap-4 md:grid-cols-2">
                @foreach ($services as $key => $service)
                    <article class="flex flex-col rounded-xl border border-white/15 bg-[#161619] p-6">
                        <h3 class="text-xl font-semibold">{{ $service['label'] }}</h3>
                        <p class="mt-3 mb-5 flex-1 leading-7 text-zinc-300">{{ $service['scope'] }}</p>
                        <a class="font-semibold text-[#ff8190] underline underline-offset-4" href="{{ route('sales.create', ['intent' => $key, 'source' => $source]) }}">Discuss {{ strtolower($service['label']) }} →</a>
                    </article>
                @endforeach
            </div>
        </section>
        <section class="mb-10 rounded-xl border border-white/15 p-6">
            <h2 class="text-2xl font-bold">What a finding looks like</h2>
            <p class="mt-2 text-sm text-zinc-300">Illustrative audit excerpt using example.org</p>
            <dl class="mt-5 grid gap-4 leading-7 md:grid-cols-3">
                <div><dt class="font-bold text-[#ff8190]">Observation</dt><dd>The pricing page is missing from the supplied sitemap. The checker can reproduce this with the example below.</dd></div>
                <div><dt class="font-bold text-[#ff8190]">Decision</dt><dd>Check that the page is public, returns HTTP 200, allows indexing and names itself as canonical. Keep private or duplicate pages out.</dd></div>
                <div><dt class="font-bold text-[#ff8190]">Verification</dt><dd>For an eligible page, update the sitemap generator and add a relevant internal link. Check the published XML for one exact URL, then verify indexing separately.</dd></div>
            </dl>
        </section>
        <section id="checker" class="mb-12 rounded-2xl bg-zinc-100 p-5 text-zinc-950 md:p-9">
            <h2 class="text-3xl font-bold">Sitemap coverage checker</h2>
            <p class="mt-3 max-w-3xl">Paste public URLs only, one per line. Use a single XML URL set or a plain list. Your entries stay in this tab. The checker compares addresses without visiting them.</p>
            <noscript>Enable JavaScript for the local comparison. You can still request a review below.</noscript>
            <div class="mt-6 grid gap-4 md:grid-cols-2">
                <label class="min-w-0 font-bold">Pages you want found
                    <textarea id="targets" maxlength="2000000" spellcheck="false" class="mt-2 block w-full rounded-lg border border-zinc-400 bg-white p-3 font-mono text-sm font-normal" rows="6" placeholder="https://example.com/pricing"></textarea>
                </label>
                <label class="min-w-0 font-bold">Sitemap XML or list of URLs
                    <textarea id="sitemap" maxlength="2000000" spellcheck="false" class="mt-2 block w-full rounded-lg border border-zinc-400 bg-white p-3 font-mono text-sm font-normal" rows="6" placeholder="https://example.com/"></textarea>
                </label>
            </div>
            <div class="my-5 flex flex-wrap gap-3 print:hidden">
                <button type="button" id="compare" class="rounded-md bg-zinc-950 px-5 py-3 font-bold text-white">Compare URLs</button>
                <button type="button" id="example" class="rounded-md border border-zinc-400 px-5 py-3 font-bold">Try an example</button>
                <button type="button" id="clear-check" class="px-3 py-3 underline">Clear</button>
            </div>
            <p id="summary" role="status" class="font-semibold"></p>
            <ul id="gaps" class="mt-3 list-inside list-disc break-all"></ul>
            <button type="button" id="print-check" hidden class="mt-4 font-bold underline print:hidden">Print or save PDF</button>
            <p class="mt-4 text-sm">Up to 2,000 URLs per list. Fragments are ignored. Paths, query strings and trailing slashes matter. Coverage alone cannot establish indexing, rankings or AI citations.</p>
            <a class="mt-5 inline-block font-bold text-[#ab0b23] underline" href="{{ route('sales.create', ['intent' => 'search_review', 'source' => 'checker']) }}">Ask for a technical review →</a>
        </section>
    </main>
    <footer class="mx-auto flex max-w-6xl flex-wrap gap-6 px-5 pb-10 text-sm text-zinc-300">
        <a href="/privacy">Privacy</a><a href="/terms">Terms</a><a href="/contact-sales">Contact sales</a>
    </footer>
</body>
</html>
