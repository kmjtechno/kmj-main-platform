<?php

namespace App\Services\Seo;

/**
 * Initial, credential-free metadata for publicly rendered Inertia pages.
 *
 * No new SSR process or database query: a product uses only the already
 * authoritative public Inertia page prop. Unknown/private pages fail closed.
 */
final class PublicInitialMetadata
{
    /** Design previews are bound to exact product identities. */
    public static function designPreview(string $slug): ?string
    {
        return [
            'kmj-360-dome' => '/assets/products/kmj-360-dome.webp',
            'kmj-agent' => '/assets/products/kmj-agent.webp',
            'kmj-calibration-pro' => '/assets/products/kmj-calibration.webp',
            'kmj-cinema-platform' => '/assets/products/kmj-cinema-platform.webp',
            'kmj-cinema-player' => '/assets/products/kmj-cinema-player.webp',
            'kmj-cloud-nexus' => '/assets/products/kmj-cloud-nexus.webp',
            'kmj-cloudos' => '/assets/products/kmj-cloudos.webp',
            'kmj-connect' => '/assets/products/kmj-connect.webp',
            'kmj-creative-studio' => '/assets/products/kmj-creative-studio.webp',
            'kmj-forge' => '/assets/products/kmj-forge.webp',
            'kmj-licensing-hub' => '/assets/products/kmj-licensing-hub.webp',
            'kmj-omnidesk' => '/assets/products/kmj-omnidesk-design-v7.webp',
            'kmj-cinecore' => '/assets/products/kmj-cinecore-design.webp',
            'kmj-calibration-studio' => '/assets/products/kmj-calibration-studio-design.webp',
        ][$slug] ?? null;
    }

    /**
     * @param  array<string, mixed>  $page
     * @return array<string, mixed>|null
     */
    public function forPage(array $page, string $origin): ?array
    {
        $component = $page['component'] ?? null;
        if (! is_string($component)) {
            return null;
        }

        $known = [
            'welcome' => ['/', 'KMJ TECHNO — Software, Mobile Apps, Cloud & AI Engineering', 'KMJ TECHNO builds software platforms, cloud systems, AI and immersive experiences.'],
            'projects' => ['/projects', 'Project planning guides | KMJ TECHNO', 'Explore example projects, compare software requirements and prepare a project brief for KMJ TECHNO.'],
            'products/index' => ['/products', 'Cloud, AI, Remote Desktop & Cinema Software | KMJ TECHNO', 'Compare KMJ cloud services, AI coding tools, remote desktop software, projector calibration and cinema systems. Check availability, demos and pricing.'],
            'company' => ['/company', 'Company — KMJ TECHNO', 'Learn how KMJ TECHNO approaches software, cloud systems, intelligent automation, immersive technology and governed digital products.'],
            'capabilities' => ['/capabilities', 'Capabilities — KMJ TECHNO', 'Explore KMJ TECHNO focus areas across cloud platforms, AI automation, immersive calibration, security, licensing and connected digital products.'],
            'trust' => ['/trust', 'Trust Center — KMJ TECHNO', 'KMJ TECHNO Trust Center: evidence-backed product lifecycle, governed access, licensing boundaries and release integrity.'],
            'legal/index' => ['/legal', 'Legal Center — KMJ TECHNO', 'KMJ TECHNO legal terms, privacy, refunds, acceptable use and cookie policies for international software and cloud services.'],
            'legal/terms' => ['/terms', 'Terms & Conditions — KMJ TECHNO', 'Terms governing access to KMJ TECHNO websites, accounts, software, cloud services, previews, licenses and digital products.'],
            'legal/privacy' => ['/privacy', 'Privacy Policy — KMJ TECHNO', 'How KMJ TECHNO collects, uses, protects, shares and retains personal data across its international software and cloud services.'],
            'legal/refund-policy' => ['/refund-policy', 'Refund & Cancellation Policy — KMJ TECHNO', 'KMJ TECHNO refund, cancellation and digital-product remedy policy for software, subscriptions, licenses and services.'],
            'legal/acceptable-use' => ['/acceptable-use', 'Acceptable Use Policy — KMJ TECHNO', 'Rules for lawful, secure and responsible use of KMJ TECHNO software, cloud systems, automation and digital services.'],
            'legal/cookie-policy' => ['/cookie-policy', 'Cookie Policy — KMJ TECHNO', 'How KMJ TECHNO uses cookies, local storage and similar technologies for security, authentication, preferences and analytics.'],
            'products/codebridge/terms' => ['/products/kmj-codebridge/terms', 'KMJ CodeBridge Terms of Service — KMJ TECHNO', 'Product-specific terms governing use of the KMJ CodeBridge ChatGPT plugin, MCP service, gateway, agent and authorized project operations.'],
            'products/codebridge/privacy' => ['/products/kmj-codebridge/privacy', 'KMJ CodeBridge Privacy Policy — KMJ TECHNO', 'How KMJ CodeBridge handles account, device, project, tool-input, diagnostic and security data when connecting ChatGPT to authorized development environments.'],
            'products/codebridge/support' => ['/products/kmj-codebridge/support', 'KMJ CodeBridge Support — KMJ TECHNO', 'Official support, security reporting and troubleshooting guidance for the KMJ CodeBridge ChatGPT plugin and MCP service.'],
        ];

        $image = '/assets/brand/kmj-social-card.webp';
        if ($component === 'products/show') {
            $product = $page['props']['product'] ?? null;
            if (! is_array($product)) {
                return null;
            }

            $slug = $product['slug'] ?? null;
            $name = $product['name'] ?? null;
            $summary = $product['summary'] ?? null;
            if (! is_string($slug) || preg_match('/^[a-z0-9]+(?:-[a-z0-9]+)*$/D', $slug) !== 1
                || ! is_string($name) || trim($name) === ''
                || ! is_string($summary) || trim($summary) === '') {
                return null;
            }

            $path = '/products/'.$slug;
            $title = self::productTitle($name, $product['eyebrow'] ?? null);
            $description = $summary;
            $image = self::designPreview($slug) ?? $image;
            $customImage = $product['image_path'] ?? null;
            if (is_string($customImage) && (
                preg_match('#^/product-artwork/[0-9a-f-]{36}\.(?:png|jpg|webp)$#D', $customImage) === 1
                || preg_match('#^/assets/products/'.preg_quote($slug, '#').'(?:-[a-z0-9-]+)?\.webp$#D', $customImage) === 1
                || ($slug === 'kmj-calibration-pro' && $customImage === '/assets/products/kmj-calibration.webp')
            )) {
                $image = $customImage;
            }
        } elseif (array_key_exists($component, $known)) {
            [$path, $title, $description] = $known[$component];
        } else {
            return null;
        }

        $base = rtrim($origin, '/');
        $canonical = $base.$path;

        // This describes only visible, verified public facts. No fake ratings,
        // reviews, offers or release availability are ever published here.
        if ($component === 'welcome') {
            $schema = [
                ['@context' => 'https://schema.org', '@type' => 'Organization', '@id' => $base.'/#organization', 'name' => 'KMJ TECHNO', 'url' => $canonical],
                ['@context' => 'https://schema.org', '@type' => 'WebSite', 'name' => 'KMJ TECHNO', 'url' => $canonical],
            ];
        } elseif ($component === 'products/show') {
            $softwareType = ($product['purchase_enabled'] ?? false) === true
                ? ['SoftwareApplication', 'Product']
                : 'SoftwareApplication';
            $schema = [
                '@context' => 'https://schema.org',
                '@id' => $canonical.'#offering',
                '@type' => ($product['content']['offering_type'] ?? 'product') === 'service' ? 'Service' : $softwareType,
                'name' => $name,
                'description' => $description,
                'url' => $canonical,
                'brand' => ['@type' => 'Brand', 'name' => 'KMJ TECHNO'],
                'additionalProperty' => [
                    '@type' => 'PropertyValue',
                    'name' => 'Lifecycle',
                    'value' => (string) ($product['lifecycle_label'] ?? ''),
                ],
            ];
            if ($slug === 'kmj-omnidesk' && $softwareType === 'SoftwareApplication' && $schema['@type'] === 'SoftwareApplication') {
                $schema['operatingSystem'] = 'Windows x64';
                $schema['applicationCategory'] = 'UtilitiesApplication';
                $schema['downloadUrl'] = 'https://github.com/kmjtechno/kmj-omnidesk-releases/releases/latest';
            }
        } else {
            $schema = [
                '@context' => 'https://schema.org',
                '@type' => match ($component) {
                    'company' => 'AboutPage',
                    'products/index', 'projects' => 'CollectionPage',
                    default => 'WebPage',
                },
                'name' => $title,
                'url' => $canonical,
            ];
        }

        if (in_array($component, ['products/index', 'projects'], true)) {
            $schema = [$schema, [
                '@context' => 'https://schema.org',
                '@type' => 'ItemList',
                'itemListElement' => $this->listItems($page['props']['products'] ?? null, $base),
            ]];
        }

        if ($component === 'products/show') {
            if (($product['content']['offering_type'] ?? 'product') === 'service') {
                unset($schema['brand'], $schema['additionalProperty']);
            }
            $schema['provider'] = [
                '@type' => 'Organization',
                '@id' => $base.'/#organization',
                'name' => 'KMJ TECHNO',
                'url' => $base.'/',
            ];
            $questions = [];
            // The route's visible answers win; they already include owner FAQs.
            $answers = $page['props']['answers'] ?? null;
            $faqs = $answers ?? $product['content']['faqs'] ?? [];
            if (is_array($faqs)) {
                // ProductAnswers already bounds owner FAQs. Keep the raw fallback capped.
                $visible = is_array($answers) ? $faqs : array_slice($faqs, 0, 13);
                foreach ($visible as $faq) {
                    if (is_array($faq) && is_string($faq['question'] ?? null) && is_string($faq['answer'] ?? null)
                        && trim($faq['question']) !== '' && trim($faq['answer']) !== '') {
                        $questions[] = ['@type' => 'Question', 'name' => $faq['question'], 'acceptedAnswer' => ['@type' => 'Answer', 'text' => $faq['answer']]];
                    }
                }
            }
            $nodes = [$schema];
            if ($questions !== []) {
                $nodes[] = ['@context' => 'https://schema.org', '@type' => 'FAQPage', 'url' => $canonical, 'mainEntity' => $questions];
            }
            $crumbs = [['Home', $base.'/'], ['Products', $base.'/products'], [$name, $canonical]];
            $nodes[] = [
                '@context' => 'https://schema.org',
                '@type' => 'BreadcrumbList',
                'itemListElement' => array_map(
                    fn (int $index, array $crumb): array => ['@type' => 'ListItem', 'position' => $index + 1, 'name' => $crumb[0], 'item' => $crumb[1]],
                    array_keys($crumbs),
                    $crumbs,
                ),
            ];
            $schema = $nodes;
        }

        $json = json_encode(
            $schema,
            JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT
                | JSON_INVALID_UTF8_SUBSTITUTE | JSON_UNESCAPED_SLASHES
        );
        if (! is_string($json)) {
            return null;
        }

        return [
            'fallback' => $this->fallback($component, $page['props'] ?? []),
            'json_ld' => $json,
            'title' => $title,
            'description' => $description,
            'canonical' => $base.$path,
            'image' => $base.$image,
            'type' => str_starts_with($component, 'legal/') || str_starts_with($component, 'products/codebridge/')
                ? 'article' : 'website',
        ];
    }

    /** The category phrase helps a title say what the product is. */
    private static function productTitle(string $name, mixed $eyebrow): string
    {
        return is_string($eyebrow) && trim($eyebrow) !== '' && $eyebrow !== 'KMJ TECHNO product catalog'
            ? $name.': '.trim($eyebrow).' — KMJ TECHNO'
            : $name.' — KMJ TECHNO';
    }

    /** @return list<array<string, mixed>> */
    private function listItems(mixed $products, string $base): array
    {
        $items = [];
        foreach (is_array($products) ? $products : [] as $product) {
            if (is_array($product) && is_string($product['slug'] ?? null) && is_string($product['name'] ?? null)) {
                $items[] = [
                    '@type' => 'ListItem',
                    'position' => count($items) + 1,
                    'name' => $product['name'],
                    'url' => $base.'/products/'.rawurlencode($product['slug']),
                ];
            }
        }

        return $items;
    }

    /**
     * Readable copy of facts already visible on the page, for crawlers that do
     * not run JavaScript.
     *
     * @return array{heading: string, summary: string, answers: array<mixed>, links: list<array{href: string, label: string, text: string}>}|null
     */
    private function fallback(string $component, mixed $props): ?array
    {
        if (! is_array($props)) {
            return null;
        }

        if ($component === 'products/show') {
            return [
                'heading' => (string) $props['product']['name'],
                'summary' => (string) $props['product']['summary'],
                'answers' => array_values(is_array($props['answers'] ?? null) ? $props['answers'] : []),
                'links' => [['href' => '/products', 'label' => 'All products', 'text' => '']],
            ];
        }

        if (! in_array($component, ['products/index', 'projects'], true) || ! is_array($props['products'] ?? null)) {
            return null;
        }

        $links = [];
        foreach ($props['products'] as $product) {
            if (is_array($product) && is_string($product['slug'] ?? null) && is_string($product['name'] ?? null)) {
                $links[] = [
                    'href' => '/products/'.rawurlencode($product['slug']),
                    'label' => $product['name'],
                    'text' => trim(($product['lifecycle_label'] ?? '').'. '.($product['summary'] ?? '')),
                ];
            }
        }

        return ['heading' => $component === 'projects' ? 'Plan your project' : 'KMJ TECHNO products', 'summary' => '', 'answers' => [], 'links' => $links];
    }
}
