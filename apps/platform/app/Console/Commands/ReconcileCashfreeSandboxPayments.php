<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\Payments\CashfreeWebhookReconciler;
use App\Services\Payments\OwnerPaymentGatewaySettings;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Schema;
use InvalidArgumentException;

/** Explicit non-production sandbox reconciliation; not scheduled or exposed over HTTP. */
final class ReconcileCashfreeSandboxPayments extends Command
{
    protected $signature = 'payments:reconcile-cashfree-sandbox {--limit=25}';

    protected $description = 'Reconcile current signed Cashfree sandbox webhooks with exact local orders and provider capture evidence';

    public function handle(CashfreeWebhookReconciler $reconciler, OwnerPaymentGatewaySettings $settings): int
    {
        if (! app()->environment(['local', 'testing', 'staging'])) {
            $this->components->warn('RECONCILIATION=SKIPPED_PRODUCTION_REVIEW_REQUIRED');

            return self::SUCCESS;
        }

        $limit = filter_var($this->option('limit'), FILTER_VALIDATE_INT, [
            'options' => ['min_range' => 1, 'max_range' => 100],
        ]);
        if ($limit === false) {
            $this->components->error('RECONCILIATION=INVALID_LIMIT');

            return self::INVALID;
        }
        if (! Schema::hasTable('payment_webhook_events')
            || ! Schema::hasColumn('payment_webhook_events', 'verifier_revision')
            || ! Schema::hasTable('commerce_provider_orders')
            || ! Schema::hasTable('commerce_provider_order_intents')
            || ! Schema::hasTable('operator_action_audits')
            || ! Schema::hasTable('commerce_orders')) {
            $this->components->warn('RECONCILIATION=SKIPPED_SCHEMA_NOT_READY');

            return self::SUCCESS;
        }

        try {
            $settings->sandboxCredentials('cashfree');
        } catch (InvalidArgumentException) {
            $this->components->warn('RECONCILIATION=SKIPPED_SANDBOX_CREDENTIALS_ABSENT');

            return self::SUCCESS;
        }
        if ($settings->webhookVerificationSnapshot('cashfree') === null) {
            $this->components->warn('RECONCILIATION=SKIPPED_VERIFIER_NOT_READY');

            return self::SUCCESS;
        }

        $result = $reconciler->reconcilePending($limit);
        $this->line(sprintf(
            'RECONCILIATION=SANDBOX_ONLY_CONFIRMED_ORDERS reconciled=%d unmatched=%d rejected=%d retry_later=%d',
            $result['reconciled'],
            $result['unmatched'],
            $result['rejected'],
            $result['retry_later'],
        ));
        $this->line('BANK_SETTLEMENT_VERIFIED=NO ENTITLEMENT_ISSUED=NO LICENSE_ISSUED=NO PAYMENT_CHARGED=NO');

        return self::SUCCESS;
    }
}
