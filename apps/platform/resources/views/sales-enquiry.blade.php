<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Discuss a project, demo or partnership | KMJ TECHNO</title>
    <meta name="description" content="Plan a projection installation, cinema integration or software rollout with KMJ TECHNO. Request a project review, demo or reseller discussion.">
    <meta name="robots" content="noindex,follow">
    <link rel="canonical" href="{{ route('sales.create') }}">
    @vite('resources/css/app.css')
</head>
<body class="min-h-screen bg-[#050c12] text-white antialiased">
<header class="border-b border-white/10">
    <div class="mx-auto flex max-w-6xl items-center justify-between gap-4 px-5 py-6 sm:px-8">
        <a href="/" class="text-lg font-black tracking-tight">KMJ <span class="text-[#ff606c]">TECHNO</span></a>
        <a href="/products" class="py-3 text-sm font-semibold text-white/80 hover:text-white">All products →</a>
    </div>
</header>
<main class="mx-auto grid max-w-6xl gap-10 px-5 py-10 sm:px-8 lg:grid-cols-5 lg:gap-16 lg:py-16">
    <section class="lg:col-span-2">
        <p class="text-xs font-bold uppercase tracking-[0.2em] text-[#ff8087]">Project enquiries</p>
        <h1 class="mt-5 text-4xl font-black tracking-tight sm:text-5xl">What would you like to build?</h1>
        <p class="mt-5 leading-7 text-slate-300">Tell us the outcome you need. We’ll use your brief to assess fit, availability and the next step.</p>
        <div class="mt-8 divide-y divide-white/10 border-y border-white/10">
            @foreach ([
                ['Projection & cinema', 'Include the venue size, projector count, screen shape and existing playback or motion equipment.'],
                ['Cloud & software', 'Describe the workflow, operating system and number of people or devices.'],
                ['Integrator partnerships', 'Share your region, installation experience and the type of customer you support.'],
            ] as [$heading, $copy])
                <details class="py-4" @if ($loop->first) open @endif>
                    <summary class="cursor-pointer py-1 font-bold">{{ $heading }}</summary>
                    <p class="mt-2 text-sm leading-6 text-slate-300">{{ $copy }}</p>
                </details>
            @endforeach
        </div>
        <p class="mt-6 text-sm leading-6 text-slate-400">No account or payment required. Preview, research and planned products are for discussion only. A request does not reserve equipment, confirm a demo or grant access.</p>
    </section>
    <section class="min-w-0 rounded-3xl border border-white/15 bg-[#101b26] p-5 shadow-2xl sm:p-8 lg:col-span-3" aria-labelledby="brief-title">
        @if (session('sales_receipt'))
            <div role="status" class="rounded-2xl border border-emerald-400/30 bg-emerald-400/5 p-6">
                <h2 id="brief-title" class="text-2xl font-bold text-emerald-300">Your brief is saved</h2>
                <p class="mt-4 text-slate-200">Keep this reference for your records.</p>
                <p class="mt-2 break-all font-mono text-sm">{{ session('sales_receipt') }}</p>
                <p class="mt-5 text-slate-300">Our team can review the request and reply to the email you provided.</p>
                <a href="/products" class="mt-6 inline-block font-bold underline">Explore products</a>
            </div>
        @else
            <h2 id="brief-title" class="text-2xl font-bold">Your project brief</h2>
            @if ($issues)
                <div role="alert" class="mt-5 rounded-xl border border-red-400/50 p-4 text-red-200">
                    <p class="font-bold">Please check the following fields</p>
                    <ul class="list-inside list-disc">@foreach ($issues as $issue)<li>{{ $issue }}</li>@endforeach</ul>
                </div>
            @endif
            @php
                $field = 'mt-2 block w-full min-w-0 rounded-xl border border-slate-600 bg-[#071018] px-3 py-3 text-base font-normal text-white focus:outline-2 focus:outline-sky-300';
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
                    <span class="mt-2 block text-xs font-normal text-slate-300">Leave out passwords, access keys and confidential information.</span>
                </label>
                <label class="min-w-0 sm:col-span-2">How did you reach us?
                    <select name="source" class="{{ $field }}" required>
                        @foreach ($sources as $key => $label)
                            <option value="{{ $key }}" @selected(($input['source'] ?? '') === $key)>{{ $label }}</option>
                        @endforeach
                    </select>
                </label>
                <div class="flex items-start gap-3 sm:col-span-2">
                    <input type="checkbox" id="consent" name="consent" required class="mt-1 size-5 shrink-0" value="1" @checked(($input['consent'] ?? '') === '1')>
                    <label for="consent" class="font-normal leading-6 text-slate-200">I agree that KMJ TECHNO may store this request and contact me about it. <a class="underline" href="/privacy">Privacy policy</a></label>
                </div>
                <button type="submit" class="min-h-12 rounded-xl bg-[#bd1325] px-5 py-3 text-base font-bold hover:bg-[#a60f1e] sm:col-span-2">Send project brief →</button>
            </form>
        @endif
    </section>
</main>
</body>
</html>
