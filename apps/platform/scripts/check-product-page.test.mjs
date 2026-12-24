import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';

const read = (path) =>
    readFileSync(new URL('../' + path, import.meta.url), 'utf8');
const page = read('resources/js/pages/products/show.tsx');

void test('product page keeps internal words and invented proof off screen', () => {
    assert.doesNotMatch(
        page,
        /Canonical|Entitlement governed|Operational boundary|verifiable authority/,
    );
    assert.match(page, /illustrative, not measured results/);
    assert.doesNotMatch(page, /aggregateRating|Most popular|trusted by/i);
});

void test('questions shown on the page are the ones published to search', () => {
    assert.match(page, /mainEntity: answers\.map/);
    assert.match(page, /answers\.map\(\(item, index\)/);
    assert.match(
        read('app/Services/Seo/PublicInitialMetadata.php'),
        /\$page\['props'\]\['answers'\]/,
    );
    assert.match(read('resources/views/app.blade.php'), /<noscript>/);
});

void test('OmniDesk evaluation separates checksums from publisher trust', () => {
    const tour = read('resources/js/components/products/omni-tour.tsx');
    const text = tour.replace(/\s+/g, ' ');
    assert.match(page, /<OmniAvailability\b/);
    assert.ok(
        tour.includes(
            'https://github.com/kmjtechno/kmj-omnidesk-releases/releases/latest',
        ),
    );
    assert.match(text, /SHA256SUMS\.txt/);
    assert.match(text, /Get-FileHash -Algorithm SHA256 \.\\installer\.exe/);
    assert.match(text, /do not run the installer/);
    assert.match(text, /matching hash does not verify the publisher/i);
    assert.doesNotMatch(tour, /INTERNAL-|\/releases\/download\/v[\d.]+/);
});

void test('OmniDesk puts the Windows download before the tour', () => {
    const source = read('resources/js/components/products/omni-tour.tsx');
    assert.match(page, /<OmniHero\b/);
    assert.ok(page.indexOf('<OmniHero') < page.indexOf('<OmniAvailability'));
    assert.match(source, /href=\{latest\}/);
    assert.match(source, /Download for Windows/);
    assert.match(source, /Design preview/);
    assert.doesNotMatch(
        read('app/Services/Commerce/PublicProductCatalog.php'),
        /KMJ OmniDesk is under development. Download and paid access are off/,
    );
});
