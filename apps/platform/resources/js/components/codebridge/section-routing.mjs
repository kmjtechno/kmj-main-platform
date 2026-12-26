// Deep links into the single canonical CodeBridge Control Center
// (/services/kmj-codebridge). Only whitelisted section names or stable
// legacy aliases/anchors are honoured; unknown hashes stay on overview.
export const CODEBRIDGE_SECTIONS = [
    'overview',
    'devices',
    'billing',
    'settings',
];

const LEGACY_SECTION_ALIAS = {
    setup: 'devices',
    usage: 'billing',
    clients: 'settings',
};

const ANCHOR_SECTION = {
    'codebridge-device-control': 'devices',
    'codebridge-usage': 'billing',
    'codebridge-plan-billing': 'billing',
    'codebridge-clients': 'settings',
    'codebridge-settings': 'settings',
};

export function codeBridgeSectionFromHash(hash) {
    if (typeof hash !== 'string') return 'overview';
    const name = hash.replace(/^#/, '').trim().toLowerCase();
    if (Object.hasOwn(ANCHOR_SECTION, name)) return ANCHOR_SECTION[name];
    if (Object.hasOwn(LEGACY_SECTION_ALIAS, name))
        return LEGACY_SECTION_ALIAS[name];
    return CODEBRIDGE_SECTIONS.includes(name) ? name : 'overview';
}

export function codeBridgeAnchorFromHash(hash) {
    if (typeof hash !== 'string') return null;
    const name = hash.replace(/^#/, '').trim().toLowerCase();
    return Object.hasOwn(ANCHOR_SECTION, name) ? name : null;
}

export function codeBridgeHashIsNavigable(hash) {
    if (typeof hash !== 'string') return false;
    const name = hash.replace(/^#/, '').trim().toLowerCase();
    return (
        name === '' ||
        Object.hasOwn(ANCHOR_SECTION, name) ||
        Object.hasOwn(LEGACY_SECTION_ALIAS, name) ||
        CODEBRIDGE_SECTIONS.includes(name)
    );
}
