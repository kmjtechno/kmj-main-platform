export type PopularGatewayId =
    | 'razorpay'
    | 'cashfree'
    | 'stripe'
    | 'paypal'
    | 'phonepe'
    | 'payu';

export type GatewayRegion = 'india' | 'global';

export interface PopularPaymentGateway {
    id: PopularGatewayId;
    name: string;
    region: GatewayRegion;
    tagline: string;
    currencies: readonly string[];
    methods: readonly string[];
    dashboardUrl: string;
    docsUrl: string;
    sandboxKeyLabel: string;
    sandboxSecretLabel: string;
    sandboxPrefixHint: string;
    steps: readonly [string, string, string];
}

export const POPULAR_PAYMENT_GATEWAYS: readonly PopularPaymentGateway[] = [
    {
        id: 'razorpay',
        name: 'Razorpay',
        region: 'india',
        tagline: 'India UPI, Cards, NetBanking & International',
        currencies: ['INR', 'USD'],
        methods: ['UPI', 'Cards', 'NetBanking', 'Wallets'],
        dashboardUrl: 'https://dashboard.razorpay.com/app/account-settings',
        docsUrl:
            'https://razorpay.com/docs/payments/payment-gateway/web-integration/standard/',
        sandboxKeyLabel: 'Test Key ID',
        sandboxSecretLabel: 'Test Key Secret',
        sandboxPrefixHint: 'rzp_test_',
        steps: [
            'Open Razorpay Test Mode -> API Keys and copy rzp_test_ Key ID + Secret.',
            'Paste keys in the encrypted vault and click Save Sandbox Credentials.',
            'Click Test Connection to verify zero-charge sandbox order creation.',
        ],
    },
    {
        id: 'cashfree',
        name: 'Cashfree',
        region: 'india',
        tagline: 'India UPI, Cards & Instant Settlements',
        currencies: ['INR'],
        methods: ['UPI', 'Cards', 'NetBanking', 'Instant Settlements'],
        dashboardUrl: 'https://merchant.cashfree.com/merchant/pg#api-key',
        docsUrl: 'https://www.cashfree.com/docs/payments/overview',
        sandboxKeyLabel: 'Sandbox App ID',
        sandboxSecretLabel: 'Sandbox Secret Key',
        sandboxPrefixHint: 'TEST',
        steps: [
            'Switch Cashfree dashboard to Sandbox and copy App ID + Secret Key.',
            'Save keys into the encrypted vault with owner confirmation.',
            'Click Test Connection to verify sandbox order readiness.',
        ],
    },
    {
        id: 'stripe',
        name: 'Stripe',
        region: 'global',
        tagline: 'Global Cards, Apple Pay, Google Pay & SEPA',
        currencies: ['USD', 'EUR', 'GBP', 'INR'],
        methods: ['Cards', 'Apple Pay', 'Google Pay', 'SEPA'],
        dashboardUrl: 'https://dashboard.stripe.com/test/apikeys',
        docsUrl: 'https://docs.stripe.com/payments/checkout',
        sandboxKeyLabel: 'Publishable Test Key',
        sandboxSecretLabel: 'Secret Test Key',
        sandboxPrefixHint: 'pk_test_ / sk_test_',
        steps: [
            'Open Stripe Test Mode -> Developers -> API Keys (pk_test_ & sk_test_).',
            'Save encrypted test keys; live sk_live_ keys are blocked in sandbox.',
            'Verify webhook signing secret (whsec_) before enabling checkout.',
        ],
    },
    {
        id: 'paypal',
        name: 'PayPal',
        region: 'global',
        tagline: 'Global PayPal Wallet & International Cards',
        currencies: ['USD', 'EUR', 'GBP'],
        methods: ['PayPal Wallet', 'Global Cards'],
        dashboardUrl:
            'https://developer.paypal.com/dashboard/applications/sandbox',
        docsUrl: 'https://developer.paypal.com/docs/checkout/',
        sandboxKeyLabel: 'Sandbox Client ID',
        sandboxSecretLabel: 'Sandbox Client Secret',
        sandboxPrefixHint: 'Sandbox REST App',
        steps: [
            'Create a PayPal Developer Sandbox REST app and copy Client ID + Secret.',
            'Store credentials encrypted in the owner payment vault.',
            'Run sandbox checkout verification before enabling live capture.',
        ],
    },
    {
        id: 'phonepe',
        name: 'PhonePe',
        region: 'india',
        tagline: 'India UPI Intent, QR & Cards',
        currencies: ['INR'],
        methods: ['UPI Intent', 'UPI QR', 'Cards'],
        dashboardUrl: 'https://business.phonepe.com/login',
        docsUrl: 'https://developer.phonepe.com/v1/docs/payment-gateway',
        sandboxKeyLabel: 'UAT Merchant ID',
        sandboxSecretLabel: 'UAT Salt Key',
        sandboxPrefixHint: 'PGTEST',
        steps: [
            'Copy UAT Merchant ID, Salt Key, and Salt Index from PhonePe Business.',
            'Save encrypted UAT credentials in the owner payment vault.',
            'Verify SHA-256 X-VERIFY webhook checksum in sandbox mode.',
        ],
    },
    {
        id: 'payu',
        name: 'PayU',
        region: 'india',
        tagline: 'India UPI, Cards, EMI & NetBanking',
        currencies: ['INR'],
        methods: ['UPI', 'Cards', 'EMI', 'NetBanking'],
        dashboardUrl: 'https://onboarding.payu.in/app/account',
        docsUrl:
            'https://docs.payu.in/docs/getting-started-with-payu-hosted-checkout',
        sandboxKeyLabel: 'Test Merchant Key',
        sandboxSecretLabel: 'Test Merchant Salt',
        sandboxPrefixHint: 'gtKFFx',
        steps: [
            'Copy Test Merchant Key and Salt from PayU Dashboard -> Developer.',
            'Save credentials encrypted in the sandbox payment vault.',
            'Verify SHA-512 callback hash before live activation.',
        ],
    },
];

export function filterGatewaysByRegion(
    region: GatewayRegion | 'all',
): PopularPaymentGateway[] {
    if (region === 'all') {
        return [...POPULAR_PAYMENT_GATEWAYS];
    }

    return POPULAR_PAYMENT_GATEWAYS.filter((g) => g.region === region);
}

export function isSandboxKeyPrefixSafe(
    provider: PopularGatewayId,
    publicKey: string,
    secretKey: string,
): boolean {
    const pub = publicKey.trim();
    const sec = secretKey.trim();
    if (!pub || !sec) {
        return false;
    }
    if (provider === 'razorpay') {
        return pub.startsWith('rzp_test_') && !pub.startsWith('rzp_live_');
    }
    if (provider === 'stripe') {
        return (
            pub.startsWith('pk_test_') &&
            sec.startsWith('sk_test_') &&
            !pub.startsWith('pk_live_') &&
            !sec.startsWith('sk_live_')
        );
    }

    return true;
}
