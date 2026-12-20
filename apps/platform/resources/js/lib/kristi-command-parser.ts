export type ParsedKristiIntent = {
    matched: boolean;
    capability: string | null;
    label: string;
    language: 'hinglish' | 'english' | 'unknown';
};

type IntentRule = {
    capability: string;
    label: string;
    englishKeywords: string[];
    hinglishKeywords: string[];
};

const INTENT_RULES: IntentRule[] = [
    {
        capability: 'fleet.status.read',
        label: 'Fleet Status Check',
        englishKeywords: ['fleet', 'mission control', 'queue', 'slots'],
        hinglishKeywords: ['fleet dikhao', 'mission status', 'kam ka status'],
    },
    {
        capability: 'revenue.summary.read',
        label: 'Revenue Pulse Check',
        englishKeywords: ['revenue', 'orders', 'sales', 'payment'],
        hinglishKeywords: ['kamai', 'order dikhao', 'paisa', 'revenue batao'],
    },
    {
        capability: 'licensing.status.read',
        label: 'Licensing Hub Check',
        englishKeywords: ['license', 'licensing', 'kslp', 'devices'],
        hinglishKeywords: ['license dikhao', 'device check'],
    },
    {
        capability: 'release.production.activate',
        label: 'Production Release Gate',
        englishKeywords: ['deploy', 'release', 'promote', 'activate'],
        hinglishKeywords: ['live karo', 'release karo', 'deploy karo'],
    },
];

export function parseKristiCommand(input: string): ParsedKristiIntent {
    const normalized = input.trim().toLowerCase();
    if (!normalized) {
        return {
            matched: false,
            capability: null,
            label: 'Empty command',
            language: 'unknown',
        };
    }

    for (const rule of INTENT_RULES) {
        if (rule.hinglishKeywords.some((kw) => normalized.includes(kw))) {
            return {
                matched: true,
                capability: rule.capability,
                label: rule.label,
                language: 'hinglish',
            };
        }
        if (rule.englishKeywords.some((kw) => normalized.includes(kw))) {
            return {
                matched: true,
                capability: rule.capability,
                label: rule.label,
                language: 'english',
            };
        }
    }

    return {
        matched: false,
        capability: null,
        label: 'Unrecognized command (fail-closed)',
        language: 'unknown',
    };
}
