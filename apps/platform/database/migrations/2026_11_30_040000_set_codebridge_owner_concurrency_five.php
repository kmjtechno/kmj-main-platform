<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $this->changeOwnerLimit(16, 5);
    }

    public function down(): void
    {
        $this->changeOwnerLimit(5, 16);
    }

    private function changeOwnerLimit(int $from, int $to): void
    {
        DB::transaction(function () use ($from, $to): void {
            $plan = DB::table('plans')->where('code', 'codebridge.owner')->lockForUpdate()->first();
            if (! $plan) {
                return; // Fresh installs seed the canonical policy later.
            }
            $product = DB::table('products')->where('id', $plan->product_id)
                ->where('slug', 'kmj-codebridge')->where('name', 'KMJ CodeBridge')
                ->where('licensing_enabled', true)->first();
            $features = json_decode((string) $plan->features, true, 32, JSON_THROW_ON_ERROR);
            $limits = json_decode((string) $plan->limits, true, 32, JSON_THROW_ON_ERROR);
            if (! $product || $plan->pricing_model !== 'internal' || $plan->status !== 'active'
                || $features !== ['read' => true, 'write' => true, 'execute' => true]
                || ! is_array($limits) || count($limits) !== 2
                || ($limits['devices'] ?? null) !== 2147483647
                || ! in_array($limits['concurrent_jobs'] ?? null, [$from, $to], true)) {
                throw new \RuntimeException('CODEBRIDGE_OWNER_POLICY_CONFLICT');
            }
            if ($limits['concurrent_jobs'] === $to) {
                return;
            }
            $limits['concurrent_jobs'] = $to;
            DB::table('plans')->where('id', $plan->id)->update([
                'limits' => json_encode($limits, JSON_THROW_ON_ERROR),
                'updated_at' => now(),
            ]);
        }, 3);
    }
};
