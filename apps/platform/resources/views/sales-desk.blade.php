<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex,nofollow">
    <title>Sales enquiries | KMJ TECHNO</title>
    @vite('resources/css/app.css')
</head>
<body class="min-h-screen bg-[#070f18] text-white antialiased">
<main class="mx-auto max-w-6xl px-5 py-10 sm:px-8">
    <header class="flex flex-wrap items-center justify-between gap-4">
        <div>
            <p class="text-xs font-bold uppercase tracking-widest text-rose-300">KMJ TECHNO · Owner</p>
            <h1 class="mt-3 text-3xl font-black tracking-tight">Sales enquiries</h1>
        </div>
        <nav class="flex flex-wrap gap-5 text-sm font-semibold">
            <a class="py-3 underline" href="/operator/website">Website controls</a>
            <a class="py-3 underline" href="/operator">Command Center</a>
        </nav>
    </header>
    <p class="mt-4 max-w-3xl text-sm leading-6 text-slate-300">Due follow-ups appear first, followed by new requests with a 30-day timeline. Contact details are self-reported. Verify the sender before sharing any private information.</p>
    @if (session('sales_saved'))
        <p role="status" class="mt-4 break-all rounded-xl bg-emerald-950 p-4 text-emerald-200">Saved {{ session('sales_saved') }}. No message sent.</p>
    @endif
    @if ($errors->any())
        <div role="alert" class="mt-4 rounded-xl bg-rose-950 p-4 text-rose-100">
            @foreach ($errors->all() as $error)<p>{{ $error }}</p>@endforeach
        </div>
    @endif
    <div class="my-7 grid grid-cols-2 gap-3 sm:grid-cols-5">
        @foreach ($stages as $key => $label)
            <a href="{{ route('sales.index', ['stage' => $key]) }}" class="rounded-2xl border border-white/15 bg-white/5 p-4 hover:border-rose-300">
                <span class="block text-sm text-slate-300">{{ $label }}</span>
                <strong class="mt-1 block text-3xl">{{ $counts[$key] ?? 0 }}</strong>
            </a>
        @endforeach
    </div>
    @php
        $field = 'mt-2 block min-h-11 w-full min-w-0 rounded-lg border border-slate-600 bg-slate-950 px-3 py-2 text-base text-white';
    @endphp
    <details class="mb-5 text-sm text-slate-300">
        <summary class="cursor-pointer font-semibold">Reported sources · all enquiries</summary>
        <ul class="mt-3 flex flex-wrap gap-x-6 gap-y-3">
            @foreach ($sources as $key => $name)<li>{{ $name }} · {{ $channels[$key] ?? 0 }}</li>@endforeach
        </ul>
    </details>
    <form method="get" action="{{ route('sales.index') }}" class="mb-6 flex flex-wrap items-end gap-4 text-sm">
        @foreach (['stage' => $stages, 'intent' => $intents] as $filter => $options)
            <label class="min-w-0">{{ $filter === 'stage' ? 'Stage' : 'Request type' }}
                <select class="{{ $field }}" name="{{ $filter }}">
                    <option value="">All</option>
                    @foreach ($options as $key => $label)
                        <option value="{{ $key }}" @selected(($filters[$filter] ?? '') === $key)>{{ $label }}</option>
                    @endforeach
                </select>
            </label>
        @endforeach
        <button type="submit" class="min-h-11 rounded-lg bg-slate-200 px-5 font-bold text-slate-900">Filter</button>
        <a class="py-3 underline" href="{{ route('sales.index') }}">Reset</a>
    </form>
    @forelse ($rows as $row)
        <article class="mb-5 grid min-w-0 gap-6 rounded-3xl border border-white/10 bg-[#101c29] p-5 sm:p-7 lg:grid-cols-2">
            <div class="min-w-0 break-words">
                <p class="text-xs font-bold uppercase tracking-wider text-rose-300">{{ $intents[$row->intent] }} · {{ $stages[$row->stage] }}</p>
                <h2 class="mt-3 text-xl font-bold">{{ $row->listing['name'] ?? ($row->product === 'general' ? 'Solution guidance' : 'Unlisted product') }}</h2>
                <p class="mt-2 text-sm text-slate-300">{{ $timelines[$row->timeline] }} · {{ $sources[$row->source] }}</p>
                <p class="mt-4 font-bold">{{ $row->contact['name'] }} · {{ $row->contact['country'] }}</p>
                <p class="break-all text-sm text-sky-200">{{ $row->contact['email'] }}</p>
                <p class="my-4 whitespace-pre-wrap text-sm leading-6 text-slate-200">{{ $row->contact['details'] }}</p>
                <p class="text-xs leading-5 text-slate-400">Received {{ \Illuminate\Support\Carbon::parse($row->created_at)->timezone('Asia/Kolkata')->format('dmY H:i') }} IST</p>
                <p class="break-all font-mono text-xs text-slate-400">{{ $row->id }}</p>
                @if ($row->listing)
                    <div class="mt-5 rounded-xl bg-slate-950/60 p-4 text-sm">
                        <a class="font-bold underline" href="{{ url('/products/'.$row->product) }}">Product details · {{ $row->listing['lifecycle_label'] }}</a>
                        <p class="mt-2 text-slate-300">{{ $row->listing['purchase_enabled'] ? 'Published reference prices' : 'Planning only · product unavailable for sale' }}</p>
                        @forelse ($row->plans as $plan)
                            <p class="mt-2">{{ $plan['name'] }} · {{ isset($plan['quote_from_minor']) ? 'from ' : '' }}₹{{ number_format(($plan['quote_from_minor'] ?? $plan['monthly_minor']) / 100, 2) }} / {{ $plan['unit'] }}{{ isset($plan['monthly_minor']) ? ' monthly' : '' }} + GST</p>
                        @empty
                            <p>No published price</p>
                        @endforelse
                    </div>
                @endif
            </div>
            <form method="post" action="{{ route('sales.update', ['id' => $row->id]) }}" class="grid min-w-0 content-start gap-4 text-sm sm:grid-cols-2">
                @csrf
                @method('PUT')
                @if ($row->follow_up && $row->follow_up <= $today)
                    <p class="font-bold text-amber-300 sm:col-span-2">Follow-up due</p>
                @endif
                <input type="hidden" name="revision" value="{{ $row->revision }}">
                <label class="min-w-0">Stage
                    <select class="{{ $field }}" name="stage">
                        @foreach ($stages as $key => $label)
                            <option value="{{ $key }}" @selected($row->stage === $key)>{{ $label }}</option>
                        @endforeach
                    </select>
                </label>
                <label class="min-w-0">Follow-up date · IST
                    <input class="{{ $field }}" type="date" name="follow_up" value="{{ $row->follow_up }}">
                </label>
                <label class="sm:col-span-2">Private scope and next step
                    <textarea class="{{ $field }}" name="scope" maxlength="1500" rows="4" placeholder="Deliverables, exclusions and verification needed">{{ $row->proposal['scope'] ?? '' }}</textarea>
                </label>
                <label class="sm:col-span-2">Draft service estimate · INR before tax
                    <input class="{{ $field }}" type="number" min="1" max="999999999" name="estimate" value="{{ $row->proposal['estimate'] ?? '' }}">
                </label>
                <p class="text-xs leading-5 text-slate-300 sm:col-span-2">A proposal needs a scope and estimate. Saving updates this record only. Use the approved order process for customer quotes and billing.</p>
                <button class="min-h-11 rounded-lg bg-[#bc1524] px-5 font-bold sm:col-span-2" type="submit">Save privately</button>
            </form>
        </article>
    @empty
        <p class="rounded-xl border border-white/15 p-8">No enquiries match this view.</p>
    @endforelse
    <nav class="flex justify-between gap-6 py-4">
        @if ($rows->previousPageUrl())<a href="{{ $rows->previousPageUrl() }}">← Previous</a>@endif
        @if ($rows->nextPageUrl())<a href="{{ $rows->nextPageUrl() }}">Next →</a>@endif
    </nav>
</main>
</body>
</html>
