<?php

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use KMJ\MainPlatform\Commerce\Models\CommercialLedgerEntry;
use KMJ\MainPlatform\Commerce\Models\CommercialOrder;
use KMJ\MainPlatform\Commerce\Services\CommercialOrderService;
use KMJ\MainPlatform\Organizations\Services\OrganizationCapabilityContext;

Route::middleware(['auth', 'verified'])->group(function (): void {
    Route::get('purchase/orders/{order}/quote', function (
        Request $request,
        string $order,
        OrganizationCapabilityContext $capabilities,
    ) {
        $user = $request->user();
        abort_unless($user instanceof User, 401);
        $record = CommercialOrder::query()
            ->whereKey($order)
            ->where('requester_user_id', $user->id)
            ->firstOrFail();
        $organization = (string) $record->getAttribute('organization_id');
        abort_unless($capabilities->allows($user->id, $organization, 'commerce.purchase'), 404);

        $evidence = CommercialLedgerEntry::query()
            ->where('order_id', $record->getKey())
            ->where('organization_id', $organization)
            ->whereIn('event_type', ['commerce.order.quote_approved', 'commerce.order.quote_accepted'])
            ->get(['event_type', 'payload'])
            ->keyBy('event_type');
        $quote = $evidence->get('commerce.order.quote_approved')?->getAttribute('payload');
        $accepted = $evidence->get('commerce.order.quote_accepted')?->getAttribute('payload');

        $response = Inertia::render('purchase-order-quote', [
            'orderId' => $record->getKey(),
            'status' => $record->getAttribute('status'),
            'quote' => is_array($quote) ? $quote : null,
            'accepted' => is_array($quote) && $accepted === $quote,
        ])->toResponse($request);
        $response->headers->set('Cache-Control', 'private, no-store');

        return $response;
    })->name('purchase.orders.quote');

    Route::post('purchase/orders/{order}/quote/accept', function (
        Request $request,
        string $order,
        OrganizationCapabilityContext $capabilities,
        CommercialOrderService $orders,
    ) {
        $user = $request->user();
        abort_unless($user instanceof User, 401);
        $record = CommercialOrder::query()
            ->whereKey($order)
            ->where('requester_user_id', $user->id)
            ->firstOrFail();
        abort_unless($capabilities->allows($user->id, (string) $record->getAttribute('organization_id'), 'commerce.purchase'), 404);

        $validated = $request->validate([
            'total_minor' => ['required', 'integer', 'min:1', 'max:2000000000000'],
        ]);

        try {
            $orders->acceptQuote($order, $user->id, (int) $validated['total_minor']);
        } catch (DomainException $exception) {
            throw ValidationException::withMessages(['total_minor' => $exception->getMessage()]);
        }

        return redirect()->route('purchase.orders.quote', ['order' => $order])
            ->with('success', 'Quote accepted. No payment has been taken.');
    })->name('purchase.orders.quote.accept');
});
