import { router } from '@inertiajs/react';
import { useState } from 'react';

export type ManagedSigningKey = {
    kid: string;
    purpose: string;
    product_id: string | null;
    public_key: string;
    status: string;
    not_before: string | null;
    not_after: string | null;
    revoked_at: string | null;
    has_managed_private_key: boolean;
};

export default function KslpSigningKeysPanel({
    signingKeys = [],
    products = [
        'KMJ_OMNIDESK',
        'KMJ_CODEBRIDGE',
        'KMJ_CINECORE',
        'KMJ_CALIBRATION_STUDIO',
        'KMJ_CLOUDOS',
        'KMJ_AUTONOMOUS_IDE',
    ],
}: {
    signingKeys?: ManagedSigningKey[];
    products?: string[];
}) {
    const [selectedProduct, setSelectedProduct] = useState(
        products[0] ?? 'KMJ_OMNIDESK',
    );
    const [busy, setBusy] = useState(false);

    const activeForSelected = signingKeys.some(
        (k) =>
            k.product_id === selectedProduct &&
            k.status === 'active' &&
            !k.revoked_at,
    );

    const triggerKeyAction = (rotate: boolean) => {
        setBusy(true);
        router.post(
            '/operator/kslp/signing-keys/generate',
            { product_id: selectedProduct, rotate },
            {
                preserveScroll: true,
                onFinish: () => setBusy(false),
            },
        );
    };

    return (
        <section
            id="signing-keys"
            aria-label="Signing Keys"
            className="bg-card rounded-2xl border p-5"
        >
            <div className="flex flex-wrap items-start justify-between gap-3">
                <div>
                    <h2 className="text-lg font-bold">
                        Signing Keys (Ed25519)
                    </h2>
                    <p className="text-muted-foreground mt-1 text-sm leading-6">
                        Database-backed Ed25519 signing keys encrypted at rest.
                        Active public keys are served automatically from{' '}
                        <code className="text-xs">
                            GET /api/v1/licensing/keys
                        </code>{' '}
                        with zero manual <code>.env</code> edits.
                    </p>
                </div>
            </div>

            <div className="mt-4 flex flex-wrap items-end gap-3">
                <label className="min-w-56 flex-1 space-y-1.5 text-sm font-semibold">
                    <span>Product</span>
                    <select
                        className="bg-background min-h-11 w-full rounded-xl border px-3"
                        value={selectedProduct}
                        onChange={(e) => setSelectedProduct(e.target.value)}
                    >
                        {products.map((productId) => (
                            <option key={productId} value={productId}>
                                {productId}
                            </option>
                        ))}
                    </select>
                </label>

                <button
                    type="button"
                    disabled={busy}
                    onClick={() => triggerKeyAction(false)}
                    className="bg-primary text-primary-foreground hover:opacity-90 min-h-11 rounded-xl px-4 py-2 text-sm font-semibold disabled:opacity-50"
                >
                    Generate &amp; Publish Signing Key
                </button>

                {activeForSelected && (
                    <button
                        type="button"
                        disabled={busy}
                        onClick={() => triggerKeyAction(true)}
                        className="hover:bg-accent min-h-11 rounded-xl border px-4 py-2 text-sm font-semibold disabled:opacity-50"
                    >
                        Rotate Key
                    </button>
                )}
            </div>

            {signingKeys.length > 0 ? (
                <div className="mt-4 overflow-x-auto">
                    <table className="w-full text-left text-sm">
                        <thead className="text-muted-foreground border-b text-xs">
                            <tr>
                                <th className="py-2 pr-3">Product</th>
                                <th className="py-2 pr-3">Key ID (KID)</th>
                                <th className="py-2 pr-3">Status</th>
                                <th className="py-2 pr-3">Public Key</th>
                                <th className="py-2">Valid Until</th>
                            </tr>
                        </thead>
                        <tbody className="divide-y">
                            {signingKeys.map((key) => (
                                <tr key={key.kid}>
                                    <td className="py-2 pr-3 font-mono text-xs">
                                        {key.product_id ?? 'GENERIC'}
                                    </td>
                                    <td className="py-2 pr-3 font-mono text-xs">
                                        {key.kid}
                                    </td>
                                    <td className="py-2 pr-3">
                                        <span className="rounded-full border px-2 py-0.5 text-xs font-semibold uppercase">
                                            {key.status}
                                        </span>
                                    </td>
                                    <td className="py-2 pr-3 font-mono text-xs">
                                        {key.public_key.slice(0, 18)}…
                                    </td>
                                    <td className="py-2 text-xs">
                                        {key.not_after ?? '—'}
                                    </td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </div>
            ) : (
                <p className="text-muted-foreground mt-4 text-sm">
                    No Ed25519 signing keys published yet. Select a product and
                    click Generate &amp; Publish Signing Key.
                </p>
            )}
        </section>
    );
}
