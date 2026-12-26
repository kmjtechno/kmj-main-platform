// Never fetch an input URL. Keep even the output on this page.
function xmlList(value) {
    if (/<!DOCTYPE|<!ENTITY/i.test(value)) {
        throw new Error('Use plain XML without a DTD or entity declarations.');
    }

    const xml = new DOMParser().parseFromString(value, 'application/xml');
    const root = xml.documentElement;
    if (root.localName !== 'urlset' || xml.querySelector('parsererror')) {
        throw new Error(
            'Use a valid XML urlset. For an index, paste a child sitemap.',
        );
    }

    return Array.from(root.children)
        .filter((node) => node.localName === 'url')
        .map((node) => {
            const locations = Array.from(node.children).filter(
                (child) => child.localName === 'loc',
            );
            if (locations.length !== 1 || !locations[0].textContent.trim()) {
                throw new Error('Each url needs exactly one loc element.');
            }

            return locations[0].textContent.trim();
        });
}

function plainList(value) {
    return value
        .split(/\r?\n/)
        .map((line) => line.trim())
        .filter(Boolean);
}

function parseList(value, allowXml) {
    if (value.length > 2000000) {
        throw new Error('Use at most two million characters per input.');
    }

    const xml = allowXml && value.trimStart().startsWith('<');
    const lines = xml ? xmlList(value) : plainList(value);
    if (!lines.length || lines.length > 2000) {
        throw new Error('Enter 1 to 2,000 URLs in each list.');
    }

    return lines.map((line) => {
        if (
            !/^https?:\/\/[^/\s]/i.test(line) ||
            /[\s\\]/.test(line)
        ) {
            throw new Error('Use a full HTTP or HTTPS URL on each line.');
        }

        let url;
        try {
            url = new URL(line);
        } catch {
            throw new Error('Use a full HTTP or HTTPS URL on each line.');
        }
        if (url.username || url.password) {
            throw new Error('Remove credentials before comparing URLs.');
        }

        url.hash = '';

        return url.href;
    });
}

export function coverage(targets, sitemap) {
    const wanted = new Set(parseList(targets, false));
    const entries = parseList(sitemap, true);
    const listed = new Set(entries);
    const missing = [...wanted].filter((url) => !listed.has(url));

    return {
        total: wanted.size,
        missing,
        duplicates: entries.length - listed.size,
    };
}

function mount() {
    const get = (id) => document.getElementById(id);
    const targets = get('targets');
    const sitemap = get('sitemap');
    const summary = get('summary');
    const gaps = get('gaps');
    const print = get('print-check');

    function reset() {
        print.hidden = true;
        gaps.replaceChildren();
        summary.textContent = '';
    }

    function compare() {
        reset();
        try {
            const result = coverage(targets.value, sitemap.value);
            const { total, missing, duplicates } = result;
            summary.textContent = [
                `${total - missing.length} of ${total} listed.`,
                duplicates + ' duplicate sitemap entries.',
                missing.length ? 'Missing pages' : 'All priority pages listed.',
            ].join(' ');
            for (const url of missing) {
                const item = document.createElement('li');
                item.textContent = url;
                gaps.appendChild(item);
            }
            print.hidden = false;
        } catch (error) {
            summary.textContent = error.message;
        }
    }

    targets.addEventListener('input', reset);
    sitemap.addEventListener('input', reset);
    get('compare').addEventListener('click', compare);
    get('clear-check').addEventListener('click', () => {
        reset();
        targets.value = '';
        sitemap.value = '';
        targets.focus();
    });
    get('example').addEventListener('click', () => {
        targets.value = 'https://example.org/\nhttps://example.org/pricing';
        sitemap.value = 'https://example.org/';
        compare();
    });
    print.addEventListener('click', () => window.print());
}

if (typeof document !== 'undefined') {
    mount();
}
