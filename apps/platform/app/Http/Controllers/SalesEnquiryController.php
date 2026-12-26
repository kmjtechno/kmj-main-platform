<?php

namespace App\Http\Controllers;

use App\Services\Commerce\PublicProductCatalog;
use App\Services\Commerce\PublishedPriceList;
use App\Services\PlatformOwnerAccess;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

final class SalesEnquiryController
{
    private const INTENTS = [
        'review' => 'Project feasibility review',
        'demo' => 'Demo request',
        'quote' => 'Scope and quotation',
        'partner' => 'Integrator or reseller partnership',
        'support' => 'Installation or support planning',
    ];

    private const SERVICES = [
        'search_review' => [
            'label' => 'Search visibility audit',
            'scope' => 'Review five agreed public pages for discovery, canonical URLs, structured data and links. Receive reproducible checks and a prioritized fix list.',
            'reply' => 'Which five public pages should customers find, and which search questions matter to you? Please send public URLs only.',
        ],
        'search_fixes' => [
            'label' => 'Technical SEO implementation',
            'scope' => 'Resolve up to three agreed issues on one site. Review the changes, before and after checks and rollback instructions.',
            'reply' => 'Which findings should we address, what framework runs your site and who approves changes? Please leave out credentials.',
        ],
        'lead_workflow' => [
            'label' => 'Lead automation',
            'scope' => 'Connect one enquiry form to one CRM. Test duplicate handling, routing, a draft response and failure recovery with sample records.',
            'reply' => 'Which form and CRM do you use, who reviews each lead and what should happen on a duplicate? Use synthetic examples only.',
        ],
        'search_monitor' => [
            'label' => 'Monthly monitoring',
            'scope' => 'Track five public pages and review changes in a monthly report. Agree on the review period and renewal terms in advance.',
            'reply' => 'Which five public pages and changes matter most? Please confirm your preferred review cadence and reporting contact.',
        ],
    ];

    private const TIMELINES = [
        'month' => 'Within 30 days',
        'quarter' => 'Within 90 days',
        'later' => 'Exploring options',
    ];

    private const SOURCES = [
        'direct' => 'Direct or other',
        'services' => 'Digital services page',
        'checker' => 'Sitemap checker',
        'products' => 'Products page',
        'product' => 'Product details',
        'referral' => 'Partner referral',
        'search' => 'Web or AI search',
        'marketplace' => 'Marketplace',
        'video' => 'Video or social media',
    ];

    private const STAGES = [
        'new' => 'New',
        'qualified' => 'Qualified',
        'demo' => 'Demo arranged',
        'proposal' => 'Proposal prepared',
        'closed' => 'Closed',
    ];

    /** @return array<string, string> */
    private static function intents(): array
    {
        return self::INTENTS + array_map(fn (array $service): string => $service['label'], self::SERVICES);
    }

    public function services(Request $request): Response
    {
        $channel = $request->query('source');

        return response()->view('digital-services', [
            'services' => self::SERVICES,
            'source' => is_string($channel) && isset(self::SOURCES[$channel]) ? $channel : 'services',
        ])->header('Cache-Control', 'private, no-store');
    }

    public function create(Request $request, PublicProductCatalog $catalog): Response
    {
        $id = (string) Str::uuid();
        $forms = $request->session()->get('sales_forms', []);
        $forms[$id] = time();
        $request->session()->put('sales_forms', array_slice($forms, -8, null, true));

        $input = $request->only('product', 'intent', 'source');
        $plan = $request->query('plan');
        if (($input['product'] ?? null) === 'kmj-omnidesk' && is_string($plan)
            && in_array($plan, ['Solo', 'Professional', 'Team', 'Business', 'Enterprise'], true)) {
            $input['intent'] = 'quote';
            $input['details'] = "I am interested in the planned KMJ OmniDesk {$plan} option. Please contact me about availability and pricing.";
        }

        return $this->form($catalog, $id, $input);
    }

    /**
     * @param  array<string, mixed>  $input
     * @param  array<int, string>  $issues
     */
    private function form(PublicProductCatalog $catalog, string $id, array $input, array $issues = []): Response
    {
        return response()->view('sales-enquiry', [
            'id' => $id,
            'products' => $catalog->all(),
            'intents' => self::intents(),
            'timelines' => self::TIMELINES,
            'sources' => self::SOURCES,
            'input' => array_filter($input, 'is_string'),
            'issues' => $issues,
        ], $issues === [] ? 200 : 422)->header('Cache-Control', 'private, no-store');
    }

    public function store(Request $request, PublicProductCatalog $catalog): Response|RedirectResponse
    {
        $id = $request->input('reference');
        abort_unless(is_string($id) && Str::isUuid($id)
            && ($request->session()->get('sales_forms', [])[$id] ?? 0) >= time() - 3600, 419);

        $input = $request->only('product', 'intent', 'source', 'timeline', 'name', 'email', 'country', 'details', 'consent', 'fax');
        $validator = Validator::make($input, [
            'product' => ['required', 'string', 'max:128', Rule::in(['general', ...array_column($catalog->all(), 'slug')])],
            'intent' => ['required', 'string', Rule::in(array_keys(self::intents()))],
            'source' => ['required', 'string', Rule::in(array_keys(self::SOURCES))],
            'timeline' => ['required', 'string', Rule::in(array_keys(self::TIMELINES))],
            'name' => ['required', 'string', 'max:100'],
            'email' => ['required', 'string', 'email:rfc', 'max:254'],
            'country' => ['required', 'string', 'max:80'],
            'details' => ['required', 'string', 'min:12', 'max:1500'],
            'consent' => ['accepted'],
            'fax' => ['prohibited'],
        ]);
        if ($validator->fails()) {
            return $this->form($catalog, $id, $input, $validator->errors()->all());
        }

        $brief = [
            'name' => $input['name'],
            'email' => $input['email'],
            'country' => $input['country'],
            'details' => $input['details'],
            'contact_consent' => true,
        ];
        $values = [
            'product' => $input['product'],
            'intent' => $input['intent'],
            'source' => $input['source'],
            'timeline' => $input['timeline'],
        ];

        try {
            DB::transaction(fn () => DB::table('sales_enquiries')->insert([
                ...$values,
                'id' => $id,
                'brief' => Crypt::encryptString(json_encode($brief, JSON_THROW_ON_ERROR)),
                'created_at' => now(),
                'updated_at' => now(),
            ]));
        } catch (UniqueConstraintViolationException) {
            $existing = DB::table('sales_enquiries')->where('id', $id)->where($values)->first();
            abort_unless($existing && self::open($existing->brief) === $brief, 409);
        }

        return redirect()->route('sales.create')->with('sales_receipt', $id);
    }

    /** @return array<string, mixed> */
    private static function open(string $payload): array
    {
        return json_decode(Crypt::decryptString($payload), true, 8, JSON_THROW_ON_ERROR);
    }

    public function index(Request $request, PlatformOwnerAccess $owner, PublishedPriceList $prices, PublicProductCatalog $catalog): HttpResponse
    {
        $owner->require($request->user());
        $filters = $request->validate([
            'stage' => ['nullable', Rule::in(array_keys(self::STAGES))],
            'intent' => ['nullable', Rule::in(array_keys(self::intents()))],
            'page' => ['sometimes', 'integer', 'min:1', 'max:100000'],
        ]);
        $today = now('Asia/Kolkata')->toDateString();
        $query = DB::table('sales_enquiries');
        foreach (['stage', 'intent'] as $filter) {
            if (! empty($filters[$filter])) {
                $query->where($filter, $filters[$filter]);
            }
        }
        $rows = $query->orderByRaw('CASE WHEN follow_up <= ? THEN 0 WHEN stage = ? AND timeline = ? THEN 1 WHEN stage = ? THEN 3 ELSE 2 END', [$today, 'new', 'month', 'closed'])
            ->orderByDesc('created_at')->orderBy('id')->paginate(10)->appends($filters);
        $products = collect($catalog->all())->keyBy('slug');
        // Only send the fields the desk displays. Keep encrypted columns and the
        // full catalog out of the page payload, and protect browser history.
        $visibleRows = [];
        foreach ($rows as $row) {
            $listing = $products->get($row->product);
            $brief = self::open($row->brief);
            $draft = $row->draft ? self::open($row->draft) : [];

            $service = self::SERVICES[$row->intent] ?? null;
            $visibleRows[] = [
                'suggestion' => $service && $row->stage !== 'closed' ? $service['reply'] : null,
                'currency' => $draft['currency'] ?? 'INR',
                'id' => $row->id,
                'revision' => (int) $row->revision,
                'received' => Carbon::parse($row->created_at)->timezone('Asia/Kolkata')->format('d M Y, H:i').' IST',
                'stage' => $row->stage,
                'intent' => $row->intent,
                'timeline' => $row->timeline,
                'source' => $row->source,
                'follow_up' => $row->follow_up,
                'due' => $row->follow_up && $row->follow_up <= $today ? 'Follow-up due' : null,
                'name' => $brief['name'],
                'email' => $brief['email'],
                'country' => $brief['country'],
                'details' => $brief['details'],
                'scope' => $draft['scope'] ?? null,
                'estimate' => $draft['estimate'] ?? null,
                'product' => $listing['name'] ?? ($row->product === 'general' ? 'Solution guidance' : 'Unlisted product'),
                'slug' => $listing['slug'] ?? null,
                'lifecycle' => $listing['lifecycle_label'] ?? null,
                'reference' => ! $listing ? null : ($listing['purchase_enabled'] ? 'Published reference prices' : 'Planning only · product unavailable for sale'),
                'plans' => $listing ? ($prices->forProduct($row->product)['plans'] ?? []) : [],
            ];
        }

        Inertia::encryptHistory();
        $response = Inertia::render('operator-sales', [
            'rows' => $visibleRows,
            'total' => $rows->total(),
            'previous' => $rows->previousPageUrl(),
            'next' => $rows->nextPageUrl(),
            'conflict' => $request->session()->get('sales_conflict'),
            'saved' => $request->session()->get('sales_saved'),
            'filters' => $filters,
            'stages' => self::STAGES,
            'intents' => self::intents(),
            'timelines' => self::TIMELINES,
            'sources' => self::SOURCES,
            'counts' => DB::table('sales_enquiries')->selectRaw('stage, COUNT(*) AS total')->groupBy('stage')->pluck('total', 'stage'),
            'channels' => DB::table('sales_enquiries')->selectRaw('source, COUNT(*) AS total')->groupBy('source')->pluck('total', 'source'),
        ])->toResponse($request);
        $response->headers->set('Cache-Control', 'private, no-store');
        $response->headers->set('X-Robots-Tag', 'noindex, nofollow');

        return $response;
    }

    public function update(Request $request, string $id, PlatformOwnerAccess $owner): RedirectResponse
    {
        $owner->require($request->user());
        $data = $request->validate([
            'revision' => ['required', 'integer', 'min:1'],
            'stage' => ['required', Rule::in(array_keys(self::STAGES))],
            'follow_up' => ['nullable', 'date_format:Y-m-d'],
            'scope' => ['nullable', 'required_if:stage,proposal', 'string', 'max:1500'],
            'currency' => ['sometimes', Rule::in(['INR', 'USD']), 'string'],
            'estimate' => ['nullable', 'required_if:stage,proposal', 'integer', 'min:1', 'max:999999999'],
        ]);
        $saved = DB::table('sales_enquiries')->where('id', $id)->where('revision', $data['revision'])->update([
            'stage' => $data['stage'],
            'follow_up' => $data['stage'] === 'closed' ? null : ($data['follow_up'] ?? null),
            'draft' => Crypt::encryptString(json_encode([
                'currency' => $data['currency'] ?? 'INR',
                'scope' => $data['scope'] ?? null,
                'estimate' => $data['estimate'] ?? null,
            ], JSON_THROW_ON_ERROR)),
            'revision' => DB::raw('revision + 1'),
            'updated_at' => now(),
        ]);
        if ($saved !== 1 && $request->header('X-Inertia')) {
            return redirect()->route('sales.index')->with('sales_conflict', $id);
        }

        abort_if($saved !== 1, 409, 'Record changed. Reload the sales desk before saving.');

        return redirect()->route('sales.index')->with('sales_saved', $id);
    }
}
