<?php

use App\Models\User;
use App\Services\Commerce\CloudOSPaidOrderEvidence;
use App\Services\Commerce\CommercialFulfillmentPolicy;
use App\Services\Commerce\CommercialProductPublisher;
use App\Services\Commerce\PublishedPlanSelection;
use App\Services\Commerce\PublishedPriceList;
use App\Services\PlatformOwnerAccess;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use KMJ\MainPlatform\Catalog\Models\Product;
use KMJ\MainPlatform\Commerce\Models\CommercialLedgerEntry;
use KMJ\MainPlatform\Commerce\Models\CommercialOrder;
use KMJ\MainPlatform\Commerce\Services\CommercialOrderService;
use KMJ\MainPlatform\Entitlements\Models\EntitlementPolicy;
use KMJ\MainPlatform\Organizations\Services\OrganizationCapabilityContext;
use KMJ\MainPlatform\Organizations\Services\OrganizationDirectory;

Route::middleware(['auth', 'verified'])->group(function (): void {
    Route::get('purchase', function (
        Request $request,
        OrganizationDirectory $organizations,
        OrganizationCapabilityContext $capabilities,
    ) {
        $user = $request->user();
        abort_unless($user instanceof User, 401);

        $organizationItems = collect($organizations->forUser($user->id))
            ->filter(fn (array $organization): bool => $capabilities->allows(
                $user->id,
                $organization['id'],
                'commerce.purchase',
            ))
            ->values();
        $authorizedOrganizationIds = $organizationItems
            ->pluck('id')
            ->map(static fn (mixed $id): string => (string) $id)
            ->all();

        $activePolicies = EntitlementPolicy::query()
            ->where('status', 'active')
            ->orderBy('capability')
            ->get(['product_id', 'capability']);
        $fulfillableProductIds = $activePolicies
            ->pluck('product_id')
            ->unique()
            ->values()
            ->all();

        $policyAuthority = app(CommercialFulfillmentPolicy::class);
        $products = Product::query()
            ->where('status', 'active')
            ->where('lifecycle', 'available')
            ->where('purchase_enabled', true)
            ->whereIn('id', $fulfillableProductIds)
            ->orderBy('name')
            ->get(['id', 'slug', 'name', 'status', 'lifecycle', 'licensing_enabled']);
        $eligibleByProduct = $products->mapWithKeys(fn (Product $product): array => [
            $product->getKey() => $policyAuthority->eligibleCapabilities(
                $product,
                $activePolicies->where('product_id', $product->getKey())->pluck('capability')->all(),
            ),
        ]);
        $products = $products->filter(fn (Product $product): bool => $eligibleByProduct->get($product->getKey()) !== [])->values();

        $organizationNames = $organizationItems
            ->mapWithKeys(fn (array $organization): array => [$organization['id'] => $organization['name']])
            ->all();
        $authorizedOrders = CommercialOrder::query()
            ->where('requester_user_id', $user->id)
            ->whereIn('organization_id', $authorizedOrganizationIds)
            ->latest('created_at')
            ->limit(20)
            ->get(['id', 'organization_id', 'product_id', 'status', 'currency', 'amount_minor', 'created_at']);
        // Order history remains readable after the owner disables new purchases.
        $productNames = Product::query()->whereIn('id', $authorizedOrders->pluck('product_id')->all())
            ->pluck('name', 'id')->all();

        $recentOrders = $authorizedOrders
            ->map(function (CommercialOrder $order) use ($organizationNames, $productNames): array {
                $organizationId = (string) $order->getAttribute('organization_id');
                $productId = (string) $order->getAttribute('product_id');

                return [
                    'id' => (string) $order->getKey(),
                    'organization_id' => $organizationId,
                    'organization_name' => $organizationNames[$organizationId] ?? $organizationId,
                    'product_id' => $productId,
                    'product_name' => $productNames[$productId] ?? $productId,
                    'status' => (string) $order->getAttribute('status'),
                    'currency' => $order->getAttribute('currency'),
                    'amount_minor' => $order->getAttribute('amount_minor'),
                    'created_at' => $order->getAttribute('created_at')?->toISOString(),
                ];
            })
            ->all();

        return Inertia::render('purchase', [
            'organizations' => $organizationItems->all(),
            'products' => $products
                ->map(fn (Product $product): array => [
                    'id' => (string) $product->getKey(),
                    'slug' => (string) $product->getAttribute('slug'),
                    'name' => (string) $product->getAttribute('name'),
                    // Owner-approved list price. The order amount is still
                    // confirmed by an operator; nothing is charged here.
                    'pricing' => app(PublishedPriceList::class)->forProduct((string) $product->getAttribute('slug')),
                    // Eligible policy capabilities, not granted access.
                    'features' => $eligibleByProduct->get($product->getKey()),
                ])
                ->all(),
            'recentOrders' => $recentOrders,
            'requestKey' => (string) Str::uuid(),
        ]);
    })->name('purchase.index');

    Route::post('purchase/orders', function (
        Request $request,
        OrganizationCapabilityContext $capabilities,
        CommercialOrderService $orders,
    ) {
        $user = $request->user();
        abort_unless($user instanceof User, 401);

        $validated = $request->validate([
            'organization_id' => ['required', 'uuid'],
            'product_id' => ['required', 'uuid'],
            'idempotency_key' => ['required', 'string', 'max:160'],
            'plan_name' => ['nullable', 'required_with:billing_period,units', 'string', 'max:96'],
            'billing_period' => ['nullable', 'required_with:plan_name,units', 'in:monthly,annual'],
            'units' => ['nullable', 'required_with:plan_name,billing_period', 'integer', 'min:1', 'max:10000'],
        ]);

        abort_unless(
            $capabilities->allows($user->id, $validated['organization_id'], 'commerce.purchase'),
            403,
        );

        DB::transaction(function () use ($validated, $user, $orders): void {
            $existing = CommercialOrder::query()
                ->where('idempotency_key', $validated['idempotency_key'])
                ->lockForUpdate()
                ->first();
            if ($existing !== null) {
                $sameScope = $existing->getAttribute('organization_id') === $validated['organization_id']
                    && $existing->getAttribute('product_id') === $validated['product_id']
                    && $existing->getAttribute('requester_user_id') === $user->id;
                if (! $sameScope) {
                    throw ValidationException::withMessages(['idempotency_key' => 'This request key was already used for different order details.']);
                }

                $requests = CommercialLedgerEntry::query()
                    ->where('order_id', $existing->getKey())
                    ->where('event_type', 'commerce.order.requested')
                    ->limit(2)->get();
                $entry = $requests->first();
                $payload = $entry?->getAttribute('payload');

                if ($requests->count() !== 1 || $entry === null
                    || $entry->getAttribute('organization_id') !== $validated['organization_id']
                    || $entry->getAttribute('actor_user_id') !== $user->id
                    || ! is_array($payload)
                    || ($payload['product_id'] ?? null) !== $validated['product_id']
                    || ($payload['status'] ?? null) !== 'requested'
                    || (array_key_exists('plan_selection', $payload) && ! is_array($payload['plan_selection']))) {
                    throw ValidationException::withMessages(['idempotency_key' => 'This request key was already used for different order details.']);
                }

                $selection = $payload['plan_selection'] ?? null;
                $sameSelection = isset($validated['plan_name'])
                    ? is_array($selection)
                        && ($selection['plan_name'] ?? null) === $validated['plan_name']
                        && ($selection['period'] ?? null) === $validated['billing_period']
                        && ($selection['units'] ?? null) === (int) $validated['units']
                    : $selection === null;

                if (! $sameSelection) {
                    throw ValidationException::withMessages(['idempotency_key' => 'This request key was already used for different order details.']);
                }

                // Return the original request, not a new quote or a purchase
                // authorization. Current prices and lifecycle are irrelevant to replay.
                return;
            }

            $product = Product::query()
                ->whereKey($validated['product_id'])
                ->where('status', 'active')
                ->where('lifecycle', 'available')
                ->where('purchase_enabled', true)
                ->lockForUpdate()
                ->firstOrFail();

            abort_unless(
                app(CommercialFulfillmentPolicy::class)->forProduct((string) $product->getKey()) !== null,
                404,
            );

            $selection = isset($validated['plan_name'])
                ? app(PublishedPlanSelection::class)->resolve(
                    (string) $product->getAttribute('slug'),
                    $validated['plan_name'],
                    $validated['billing_period'],
                    (int) $validated['units'],
                )
                : null;

            try {
                $orders->request(
                    $validated['organization_id'],
                    $validated['product_id'],
                    $user->id,
                    $validated['idempotency_key'],
                    $selection,
                );
            } catch (DomainException) {
                throw ValidationException::withMessages(['idempotency_key' => 'This request key was already used for different order details.']);
            }
        });

        return redirect()
            ->route('purchase.index')
            ->with('success', 'Purchase request submitted for operator confirmation.');
    })->name('purchase.orders.store');
});

Route::middleware(['auth', 'verified', 'password.confirm'])
    ->prefix('operator')
    ->name('operator.')
    ->group(function (): void {
        Route::post('products', function (
            Request $request,
            PlatformOwnerAccess $access,
            CommercialProductPublisher $products,
        ) {
            $user = $request->user();
            abort_unless($user instanceof User, 401);
            $access->require($user);

            $validated = $request->validate([
                'slug' => ['required', 'string', 'max:96', 'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/'],
                'name' => ['required', 'string', 'min:2', 'max:160'],
            ]);

            $products->publish($validated['slug'], $validated['name']);

            return redirect()
                ->route('operator.index')
                ->with('success', 'Product and entitlement policy saved. New purchases still require the product purchase control and eligibility.');
        })->name('products.store');

        Route::get('orders/{order}/quote', function (
            Request $request,
            string $order,
            PlatformOwnerAccess $access,
        ) {
            $user = $request->user();
            abort_unless($user instanceof User, 401);
            $access->require($user);

            $commercialOrder = CommercialOrder::query()->findOrFail($order);
            $evidence = CommercialLedgerEntry::query()
                ->where('order_id', $commercialOrder->getKey())
                ->where('organization_id', $commercialOrder->getAttribute('organization_id'))
                ->whereIn('event_type', ['commerce.order.requested', 'commerce.order.quote_approved', 'commerce.order.quote_accepted'])
                ->get(['event_type', 'payload', 'actor_user_id'])
                ->keyBy('event_type');
            $requested = $evidence->get('commerce.order.requested')?->getAttribute('payload');
            $quote = $evidence->get('commerce.order.quote_approved')?->getAttribute('payload');
            $plan = is_array($requested) ? ($requested['plan_selection'] ?? null) : null;

            // Read-only illustration anchored to the recorded confirmation
            // instant. It is not an approved service commencement or grant.
            $paidTermPreview = null;
            if (is_array($plan) && $commercialOrder->getAttribute('status') === 'confirmed') {
                $paidTermPreview = ['status' => 'review_required'];
                $confirmedAt = $commercialOrder->getAttribute('confirmed_at');
                if ($confirmedAt instanceof DateTimeInterface) {
                    try {
                        $term = app(CloudOSPaidOrderEvidence::class)->inspect(
                            (string) $commercialOrder->getKey(),
                            (string) $commercialOrder->getAttribute('organization_id'),
                            $confirmedAt,
                        );
                        $paidTermPreview = [
                            'status' => 'illustration_only',
                            'plan' => $term['plan'],
                            'period' => $term['period'],
                            'starts_at' => $term['starts_at']->toISOString(),
                            'expires_at' => $term['expires_at']->toISOString(),
                        ];
                    } catch (DomainException) {
                        // Unsupported product, disputed evidence or any refund
                        // must never be presented as an eligible paid term.
                    }
                }
            }

            $response = Inertia::render('operator-order-quote', [
                'order' => [
                    'id' => $commercialOrder->getKey(),
                    'status' => $commercialOrder->getAttribute('status'),
                    'product_id' => $commercialOrder->getAttribute('product_id'),
                    'organization_id' => $commercialOrder->getAttribute('organization_id'),
                ],
                'plan' => is_array($plan) ? $plan : null,
                'paidTermPreview' => $paidTermPreview,
                'quote' => is_array($quote) ? $quote : null,
                'accepted' => is_array($quote)
                    && $evidence->get('commerce.order.quote_accepted')?->getAttribute('payload') === $quote
                    && $evidence->get('commerce.order.quote_accepted')->getAttribute('actor_user_id') === $commercialOrder->getAttribute('requester_user_id'),
            ])->toResponse($request);
            $response->headers->set('Cache-Control', 'private, no-store');

            return $response;
        })->name('orders.quote.show');

        Route::post('orders/{order}/quote', function (
            Request $request,
            string $order,
            PlatformOwnerAccess $access,
            CommercialOrderService $orders,
        ) {
            $user = $request->user();
            abort_unless($user instanceof User, 401);
            $access->require($user);

            $validated = $request->validate([
                'subtotal_minor' => ['required', 'integer', 'min:1', 'max:1000000000000'],
                'tax_minor' => ['required', 'integer', 'min:0', 'max:1000000000000'],
            ]);

            try {
                $orders->approveQuote($order, $user->id, (int) $validated['subtotal_minor'], (int) $validated['tax_minor']);
            } catch (DomainException $exception) {
                throw ValidationException::withMessages(['subtotal_minor' => $exception->getMessage()]);
            }

            return redirect()
                ->route('operator.index')
                ->with('success', 'Quote approved. No payment has been confirmed.');
        })->name('orders.quote');

        Route::post('orders/{order}/confirm', function (
            Request $request,
            string $order,
            PlatformOwnerAccess $access,
            CommercialOrderService $orders,
        ) {
            $user = $request->user();
            abort_unless($user instanceof User, 401);
            $access->require($user);

            $validated = $request->validate([
                'currency' => ['required', 'string', 'size:3', 'regex:/^[A-Za-z]{3}$/'],
                'amount_minor' => ['required', 'integer', 'min:1'],
                'confirmation_reference' => ['required', 'string', 'max:160'],
            ]);

            try {
                $orders->confirm(
                    $order,
                    $user->id,
                    $validated['currency'],
                    $validated['amount_minor'],
                    $validated['confirmation_reference'],
                );
            } catch (DomainException $exception) {
                throw ValidationException::withMessages(['amount_minor' => $exception->getMessage()]);
            }

            return redirect()
                ->route('operator.index')
                ->with('success', 'Payment evidence confirmed. Entitlement still requires explicit fulfillment.');
        })->name('orders.confirm');
    });
