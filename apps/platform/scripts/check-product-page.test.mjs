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
    assert.match(source, /href="#pricing"/);
    assert.match(source, /Design preview/);
    assert.doesNotMatch(
        read('app/Services/Commerce/PublicProductCatalog.php'),
        /KMJ OmniDesk is under development. Download and paid access are off/,
    );
});

void test('OmniDesk uses one source for the tour, profiles and comparisons', () => {
    const guide = read('resources/js/components/products/omni-guide.tsx');
    const css = read('resources/js/components/products/omni-guide.css');
    assert.equal((guide.match(/    icon: \w+,/g) ?? []).length, 19);
    assert.equal((guide.match(/topics\.map\(/g) ?? []).length, 3);
    assert.match(guide, /aria-expanded=/);
    assert.match(guide, /scope="row"/);
    assert.match(guide, /scope="col"/);
    assert.match(guide, /2026-12-24/);
    for (const domain of ['anydesk.com', 'teamviewer.com', 'rustdesk.com']) {
        assert.ok(
            !guide.includes(domain),
            `Vendor URL leaked into public comparison: ${domain}`,
        );
    }
    assert.match(css, /prefers-reduced-motion: no-preference/);
    assert.match(guide, /rupees\(amount\)/);
    assert.match(guide, /aria-pressed=\{annual\}/);
    assert.match(guide, /Yearly price unpublished/);
    assert.match(guide, /plan\.annual_minor\s*\*\s*count/);
    assert.match(guide, /plan\.monthly_minor\s*\*\s*count/);
    assert.match(guide, /Paid access is not\s+available yet/);
    assert.doesNotMatch(guide, /href=\{sources/);
    assert.match(guide, /\{ref\[0\]\}/);
    assert.match(css, /od-plan-featured/);
    assert.match(css, /od-feature-grid/);
    assert.match(guide, /plan\.minimum_units/);
    assert.match(guide, /intent=quote&plan=/);
    assert.match(guide, /enquiryForPlan\(\s*contact,\s*plan\.name,?\s*\)/);
    assert.match(guide, /enquiryForPlan\(contact, 'Business'\)/);
    assert.match(guide, /enquiryForPlan\(contact, 'Enterprise'\)/);
    assert.match(page, /pricing && !omniPreview/);
    assert.doesNotMatch(guide, /["']\/(purchase|checkout)|₹\d/);
    const prices = JSON.parse(read('resources/pricing/published-prices.json'));
    const team = prices.products['kmj-omnidesk'].find((p) => p.name === 'Team');
    assert.equal(team.monthly_minor * team.minimum_units, 119700);
    assert.equal(team.annual_minor * team.minimum_units, 1197000);
});

void test('OmniDesk evaluation metadata matches the Windows download', () => {
    const initial = read('app/Services/Seo/PublicInitialMetadata.php');
    for (const value of ['Windows x64', 'UtilitiesApplication']) {
        assert.ok(page.includes(value) && initial.includes(value));
    }
    assert.match(page, /downloadUrl: latest/);
    assert.ok(
        initial.includes(
            'https://github.com/kmjtechno/kmj-omnidesk-releases/releases/latest',
        ),
    );
    assert.match(
        read('app/Services/Seo/ProductAnswers.php'),
        /installer is unsigned/,
    );
});
