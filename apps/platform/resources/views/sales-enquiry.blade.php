<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Discuss a project, demo or partnership | KMJ TECHNO</title>
    <meta name="description" content="Request a remote website audit, workflow integration or software rollout with KMJ TECHNO. Request a project review, demo or reseller discussion.">
    <meta name="robots" content="noindex,follow">
    <link rel="canonical" href="{{ route('sales.create') }}">
    @vite('resources/css/app.css')
</head>
<body class="min-h-screen bg-[#030b10] text-[#f4f6fa] antialiased" style="font-family: Arial, Helvetica, sans-serif;">
<div class="w-full border-b border-white/10 bg-[#030b10]">
    <div class="mx-auto flex h-8 max-w-[1680px] items-center justify-end gap-4 px-[3%] text-[11.5px] font-semibold text-[#b9c4d1]">
        <a href="mailto:info@kmjtechno.com" class="hover:text-[#ff6a72]">info@kmjtechno.com</a>
        <span class="h-3 w-px bg-white/15" aria-hidden="true"></span>
        <a href="tel:+919200097888" class="hover:text-[#ff6a72]">+91-9200097888</a>
    </div>
</div>
<header class="border-b border-[#343b45] bg-[#05090d]">
    <div class="mx-auto flex h-[76px] max-w-[1680px] items-center justify-between gap-6 px-[3%]">
        <a href="/" class="flex shrink-0 flex-col leading-none">
            <span class="text-xl font-black tracking-tight text-white">KMJ <span class="text-[#ff1230]">TECHNO</span></span>
            <span class="mt-1 text-[9.5px] font-semibold tracking-[0.18em] text-[#9aa6b5]">INNOVATE | BUILD | SCALE</span>
        </a>
        <nav class="hidden items-center gap-6 text-[13px] font-semibold text-[#e2e8f0] md:flex">
            <a href="/" class="hover:text-white">Home</a>
            <a href="/products" class="hover:text-white">Products</a>
            <a href="/capabilities" class="hover:text-white">Solutions</a>
            <a href="/#industries" class="hover:text-white">Industries</a>
            <a href="/projects" class="hover:text-white">Resources</a>
            <a href="/#contact" class="hover:text-white">Support</a>
            <a href="/contact-sales" class="border-b-2 border-[#ff1230] pb-1 text-white">Contact Us</a>
        </nav>
        <div class="flex items-center gap-3">
            <a href="/login" class="inline-flex min-h-[38px] items-center rounded-md border border-[#48515c] px-4 text-xs font-semibold text-white hover:border-white/60">Sign in</a>
        </div>
    </div>
</header>
<main class="mx-auto grid max-w-[1440px] gap-10 px-[3%] py-12 lg:grid-cols-5 lg:gap-16 lg:py-16">
    <section class="lg:col-span-2">
        <p class="text-xs font-bold uppercase tracking-[0.2em] text-[#ff4d63]">Project enquiries</p>
        <h1 class="mt-4 text-4xl font-black tracking-tight text-white sm:text-5xl">What would you like to build?</h1>
        <p class="mt-5 leading-7 text-[#b9c4d1]">Tell us the outcome you need. We’ll use your brief to assess fit, availability and the next step.</p>
        <div class="mt-8 divide-y divide-[#343b45] border-y border-[#343b45]">
            @foreach ([
                ['Digital services', 'For a search review, share public pages and a goal. For lead automation, name the form, CRM and handoff you want to improve.'],
                ['Projection & cinema', 'Include the venue size, projector count, screen shape and existing playback or motion equipment.'],
                ['Cloud & software', 'Describe the workflow, operating system and number of people or devices.'],
                ['Integrator partnerships', 'Share your region, installation experience and the type of customer you support.'],
            ] as [$heading, $copy])
                <details class="py-4" @if ($loop->first) open @endif>
                    <summary class="cursor-pointer py-1 font-bold text-white">{{ $heading }}</summary>
                    <p class="mt-2 text-sm leading-6 text-[#b9c4d1]">{{ $copy }}</p>
                </details>
            @endforeach
        </div>
        <a class="mt-5 inline-block font-bold text-[#ff6a72] underline" href="/digital-services">Compare remote services and check your sitemap</a>
        <p class="mt-6 text-sm leading-6 text-[#8c98a8]">No account or payment required. Preview, research and planned products are for discussion only. A request does not reserve equipment, confirm a demo or grant access.</p>
    </section>
    <section class="min-w-0 rounded-2xl border border-[#343b45] bg-[#05090d] p-5 shadow-2xl sm:p-8 lg:col-span-3" aria-labelledby="brief-title">
        @if (session('sales_receipt'))
            <div role="status" class="rounded-xl border border-emerald-400/30 bg-emerald-400/5 p-6">
                <h2 id="brief-title" class="text-2xl font-bold text-emerald-300">Your brief is saved</h2>
                <p class="mt-4 text-[#e2e8f0]">Keep this reference for your records.</p>
                <p class="mt-2 break-all font-mono text-sm text-white">{{ session('sales_receipt') }}</p>
                <p class="mt-5 text-[#b9c4d1]">Our team can review the request and reply to the email you provided.</p>
                <a href="/products" class="mt-6 inline-block font-bold text-[#ff4d63] underline">Explore products</a>
            </div>
        @else
            <h2 id="brief-title" class="text-2xl font-bold text-white">Your project brief</h2>
            @if ($issues)
                <div role="alert" class="mt-5 rounded-xl border border-[#ff3751]/60 bg-[#ff1230]/10 p-4 text-red-200">
                    <p class="font-bold">Please check the following fields</p>
                    <ul class="list-inside list-disc">@foreach ($issues as $issue)<li>{{ $issue }}</li>@endforeach</ul>
                </div>
            @endif
            @php
                $field = 'mt-2 block w-full min-w-0 rounded-lg border border-[#343b45] bg-[#030b10] px-3 py-3 text-base font-normal text-white focus:border-[#ff3751] focus:outline-none';
            @endphp
            <form method="post" action="{{ route('sales.store') }}" class="mt-6 grid min-w-0 gap-5 text-sm font-semibold sm:grid-cols-2">
                @csrf
                <input type="hidden" name="reference" value="{{ $id }}">
                <label hidden>Leave empty<input type="text" name="fax" tabindex="-1" autocomplete="off"></label>
                <label class="min-w-0 sm:col-span-2">Product or project
                    <select class="{{ $field }}" name="product" required>
                        <option value="general">Help me choose a solution</option>
                        @foreach ($products as $product)
                            <option value="{{ $product['slug'] }}" @selected(($input['product'] ?? '') === $product['slug'])>{{ $product['name'] }} · {{ $product['lifecycle_label'] }}</option>
                        @endforeach
                    </select>
                </label>
                <label class="min-w-0 sm:col-span-2">How can we help?
                    <select name="intent" required class="{{ $field }}">
                        @foreach ($intents as $key => $label)
                            <option value="{{ $key }}" @selected(($input['intent'] ?? '') === $key)>{{ $label }}</option>
                        @endforeach
                    </select>
                </label>
                <label class="min-w-0">Your name
                    <input class="{{ $field }}" type="text" name="name" autocomplete="name" required maxlength="100" value="{{ $input['name'] ?? '' }}">
                </label>
                <label class="min-w-0">Email for our reply
                    <input class="{{ $field }}" type="email" name="email" autocomplete="email" required maxlength="254" value="{{ $input['email'] ?? '' }}">
                </label>
                <label class="min-w-0">Country or region
                    <input class="{{ $field }}" name="country" autocomplete="country-name" required maxlength="80" value="{{ $input['country'] ?? '' }}">
                </label>
                <label class="min-w-0">Target start
                    <select name="timeline" class="{{ $field }}" required>
                        @foreach ($timelines as $key => $label)
                            <option value="{{ $key }}" @selected(($input['timeline'] ?? 'later') === $key)>{{ $label }}</option>
                        @endforeach
                    </select>
                </label>
                <label class="min-w-0 sm:col-span-2">Project details
                    <textarea class="{{ $field }}" name="details" required minlength="12" maxlength="1500" rows="4" placeholder="What should work when the project is complete?">{{ $input['details'] ?? '' }}</textarea>
                    <span class="mt-2 block text-xs font-normal text-[#8c98a8]">Leave out passwords, access keys and confidential information.</span>
                </label>
                <label class="min-w-0 sm:col-span-2">How did you reach us?
                    <select name="source" class="{{ $field }}" required>
                        @foreach ($sources as $key => $label)
                            <option value="{{ $key }}" @selected(($input['source'] ?? '') === $key)>{{ $label }}</option>
                        @endforeach
                    </select>
                </label>
                <div class="flex items-start gap-3 sm:col-span-2">
                    <input type="checkbox" id="consent" name="consent" required class="mt-1 size-5 shrink-0 accent-[#c1121f]" value="1" @checked(($input['consent'] ?? '') === '1')>
                    <label for="consent" class="font-normal leading-6 text-[#cbd5e1]">I agree that KMJ TECHNO may store this request and contact me about it. <a class="text-[#ff6a72] underline" href="/privacy">Privacy policy</a></label>
                </div>
                <button type="submit" class="min-h-12 rounded-lg bg-[#c1121f] px-5 py-3 text-base font-bold text-white transition hover:bg-[#a60f1e] sm:col-span-2">Send project brief →</button>
            </form>
        @endif
    </section>
</main>
<footer class="mt-10 border-t border-[#343b45] bg-[#05090d]">
    <div class="mx-auto flex max-w-[1680px] flex-col items-center justify-between gap-4 px-[3%] py-8 text-xs text-[#8c98a8] sm:flex-row">
        <p>© {{ date('Y') }} KMJ TECHNO. All rights reserved.</p>
        <div class="flex flex-wrap items-center gap-5">
            <a href="/products" class="hover:text-white">Products</a>
            <a href="/privacy" class="hover:text-white">Privacy</a>
            <a href="mailto:info@kmjtechno.com" class="hover:text-[#ff6a72]">info@kmjtechno.com</a>
            <a href="tel:+919200097888" class="hover:text-[#ff6a72]">+91-9200097888</a>
        </div>
    </div>
</footer>
</body>
</html>
