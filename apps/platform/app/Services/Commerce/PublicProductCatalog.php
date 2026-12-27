<?php

namespace App\Services\Commerce;

use KMJ\MainPlatform\Catalog\Models\Product;
use KMJ\MainPlatform\Entitlements\Models\EntitlementPolicy;

final class PublicProductCatalog
{
    /**
     * @return array<int, array<string, mixed>>
     */
    public function all(): array
    {
        return Product::query()
            ->where('is_public', true)
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get()
            ->map(fn (Product $product): ?array => $this->present($product))
            ->filter()
            ->values()
            ->all();
    }

    /**
     * @return array<int, string>
     */
    public function slugs(): array
    {
        return $this->publicSlugs();
    }

    /**
     * @return array<string, mixed>|null
     */
    public function find(string $slug): ?array
    {
        return $this->present(
            Product::query()
                ->where('slug', $slug)
                ->where('is_public', true)
                ->first(),
        );
    }

    /**
     * @return array<int, string>
     */
    private function publicSlugs(): array
    {
        return [
            CloudOSProductCatalog::SLUG,
            KmjProductCatalog::CALIBRATION_SLUG,
            KmjProductCatalog::FORGE_SLUG,
            KmjProductCatalog::CONNECT_SLUG,
            KmjProductCatalog::OMNIDESK_SLUG,
            KmjProductCatalog::CODEBRIDGE_SLUG,
            KmjProductCatalog::AUTONOMOUS_IDE_SLUG,
            KmjProductCatalog::CLOUD_NEXUS_SLUG,
            KmjProductCatalog::AGENT_SLUG,
            KmjProductCatalog::CREATIVE_STUDIO_SLUG,
            KmjProductCatalog::CINEMA_PLATFORM_SLUG,
            KmjProductCatalog::DOME_SLUG,
            KmjProductCatalog::CINEMA_PLAYER_SLUG,
            KmjProductCatalog::IMMERSIVE_CINEMA_SUITE_SLUG,
            KmjProductCatalog::LICENSING_HUB_SLUG,
        ];
    }

    /**
     * @return array<string, mixed>|null
     */
    private function present(?Product $product): ?array
    {
        if ($product === null) {
            return null;
        }

        $presented = match ((string) $product->getAttribute('slug')) {
            CloudOSProductCatalog::SLUG => $this->cloudOS($product),
            KmjProductCatalog::CALIBRATION_SLUG => $this->calibration(),
            KmjProductCatalog::FORGE_SLUG => $this->forge(),
            KmjProductCatalog::OMNIDESK_SLUG => $this->omniDesk(),
            KmjProductCatalog::CODEBRIDGE_SLUG => $this->codeBridge(),
            KmjProductCatalog::CONNECT_SLUG => $this->connect(),
            KmjProductCatalog::CLOUD_NEXUS_SLUG => $this->cloudNexus(),
            KmjProductCatalog::AGENT_SLUG => $this->agent(),
            KmjProductCatalog::CREATIVE_STUDIO_SLUG => $this->creativeStudio(),
            KmjProductCatalog::CINEMA_PLATFORM_SLUG => $this->cinemaPlatform(),
            KmjProductCatalog::DOME_SLUG => $this->developmentProduct(slug: KmjProductCatalog::DOME_SLUG, name: KmjProductCatalog::DOME_NAME, lifecycle: 'development', lifecycleLabel: 'Research', eyebrow: 'Dome projection software', headline: 'Plan a show for a curved screen or a full dome.', summary: 'KMJ 360 Dome is a projection project for planetariums and immersive venues. Explore how its focus on curved screens differs from motion cinema.', status: 'The product is defined. A customer release is not yet verified.', proof: [['title' => 'Its own product', 'detail' => 'KMJ 360 Dome is separate from the Cinema Platform.', 'state' => 'platform-verified'], ['title' => 'Checks before sale', 'detail' => 'Purchase stays off until release and installation evidence is accepted.', 'state' => 'fail-closed']]),
            KmjProductCatalog::CINEMA_PLAYER_SLUG => $this->developmentProduct(slug: KmjProductCatalog::CINEMA_PLAYER_SLUG, name: KmjProductCatalog::CINEMA_PLAYER_NAME, lifecycle: 'development', lifecycleLabel: 'Research', eyebrow: 'Cinema playback software', headline: 'Focus on film playback in the projection booth.', summary: 'KMJ Cinema Player is a dedicated playback project for projection teams. Compare its scope with the motion and effects controls planned for KMJ Cinema Platform.', status: 'Under development. There is no public release yet.', proof: [['title' => 'Focused on playback', 'detail' => 'Cinema Player is separate from the wider Cinema Platform.', 'state' => 'platform-verified'], ['title' => 'Not released', 'detail' => 'Download and purchase stay off until a release is accepted.', 'state' => 'fail-closed']]),
            KmjProductCatalog::IMMERSIVE_CINEMA_SUITE_SLUG => $this->developmentProduct(slug: KmjProductCatalog::IMMERSIVE_CINEMA_SUITE_SLUG, name: KmjProductCatalog::IMMERSIVE_CINEMA_SUITE_NAME, lifecycle: 'roadmap', lifecycleLabel: 'Planned', eyebrow: 'Immersive cinema formats', headline: 'Explore immersive formats from 5D to 16D.', summary: 'KMJ Immersive Cinema Suite is a planned family of experiences for attraction operators covering 5D, 7D, 9D, 12D, 14D, 16D and 5DX.', status: 'Planned. It is not on sale yet.', proof: [['title' => 'One family', 'detail' => 'All the formats sit in one product, so you do not need to compare separate ones.', 'state' => 'platform-verified'], ['title' => 'Not released', 'detail' => 'No format is offered until its release is verified.', 'state' => 'fail-closed']], variants: ['5D', '7D', '9D', '12D', '14D', '16D', '5DX']),
            KmjProductCatalog::LICENSING_HUB_SLUG => $this->developmentProduct(slug: KmjProductCatalog::LICENSING_HUB_SLUG, name: KmjProductCatalog::LICENSING_HUB_NAME, lifecycle: 'development', lifecycleLabel: 'Research', eyebrow: 'Software licence management', headline: 'Control who can activate your software.', summary: 'KMJ Licensing Hub is a software licensing project for publishers. Test workflows cover issuing, checking and revoking licences before a customer rollout.', status: 'A test version of licensing works. Production licensing is not ready for customers.', proof: [['title' => 'Test licensing', 'detail' => 'Test licences can be issued, checked and revoked.', 'state' => 'repository-verified'], ['title' => 'Production keys not enabled', 'detail' => 'Production signing stays off until it is separately approved and verified.', 'state' => 'fail-closed']]),
            default => $this->ownerManagedProduct($product),
        };

        $slug = (string) $product->getAttribute('slug');

        return [
            ...$this->applyManagement($product, $presented),
            'use_case' => match ($slug) {
                CloudOSProductCatalog::SLUG => [
                    'audience' => 'IT administrators',
                    'example' => 'Check which plan covers your organisation before requesting access.',
                ],
                KmjProductCatalog::CALIBRATION_SLUG => [
                    'audience' => 'AV integrators',
                    'example' => 'Review the pattern capture sequence before connecting a camera or projector.',
                ],
                KmjProductCatalog::OMNIDESK_SLUG => [
                    'audience' => 'IT support teams',
                    'example' => 'Plan remote assistance for a colleague working on a limited connection.',
                ],
                KmjProductCatalog::CINEMA_PLATFORM_SLUG => [
                    'audience' => 'Cinema integrators',
                    'example' => 'Plan when a seat movement or a physical effect should match a scene.',
                ],
                KmjProductCatalog::DOME_SLUG => [
                    'audience' => 'Dome operators',
                    'example' => 'Scope a show for a wraparound screen without assuming seat motion.',
                ],
                KmjProductCatalog::CINEMA_PLAYER_SLUG => [
                    'audience' => 'Projectionists',
                    'example' => 'Choose a playback tool when your screening does not require motion cues.',
                ],
                KmjProductCatalog::IMMERSIVE_CINEMA_SUITE_SLUG => [
                    'audience' => 'Attraction operators',
                    'example' => 'Shortlist cinema formats for a new attraction before specifying equipment.',
                ],
                KmjProductCatalog::LICENSING_HUB_SLUG => [
                    'audience' => 'Software publishers',
                    'example' => 'Test what happens to product access when a licence is revoked.',
                ],
                KmjProductCatalog::CODEBRIDGE_SLUG => [
                    'audience' => 'Engineering leads',
                    'example' => 'Give a coding assistant a specific project to inspect and review its results.',
                ],
                KmjProductCatalog::FORGE_SLUG => [
                    'audience' => 'Development teams',
                    'example' => 'Trace a proposed change from its original requirement to the tests that cover it.',
                ],
                KmjProductCatalog::AGENT_SLUG => [
                    'audience' => 'Software developers',
                    'example' => 'Investigate a failing test and check whether a proposed fix resolves it.',
                ],
                KmjProductCatalog::CONNECT_SLUG => [
                    'audience' => 'IT managers',
                    'example' => 'Evaluate account-based access for staff working away from their usual computer.',
                ],
                KmjProductCatalog::CLOUD_NEXUS_SLUG => [
                    'audience' => 'Platform engineers',
                    'example' => 'Review application code alongside the work needed to operate a KMJ service.',
                ],
                KmjProductCatalog::AUTONOMOUS_IDE_SLUG => [
                    'audience' => 'Distributed developers',
                    'example' => 'Plan how to review an AI-assisted change in a cloud workspace.',
                ],
                KmjProductCatalog::CREATIVE_STUDIO_SLUG => [
                    'audience' => 'Creative teams',
                    'example' => 'Break a script into scenes and map the visuals, narration and sound each needs.',
                ],
                default => null,
            },
            'category' => $this->categoryForProduct($product),
            'family' => str_contains($slug, 'cinema') || $slug === KmjProductCatalog::DOME_SLUG
                ? 'KMJ Cinema & Immersive Systems'
                : null,
        ];
    }

    private function categoryForProduct(Product $product): string
    {
        $category = (string) $product->getAttribute('category');

        return match ($category) {
            'cloud' => 'Cloud & Infrastructure',
            'cinema' => 'Cinema & Immersive',
            'industrial' => 'Industrial & Calibration',
            'developer' => 'Developer & AI',
            'business' => 'Business & Platform',
            default => $this->categoryForSlug((string) $product->getAttribute('slug')),
        };
    }

    /**
     * A governed owner-created public listing is a status page, never an
     * implicit signed license, download, public proof, or checkout.
     *
     * @return array<string, mixed>
     */
    private function ownerManagedProduct(Product $product): array
    {
        $name = (string) $product->getAttribute('name');
        $slug = (string) $product->getAttribute('slug');
        $summary = trim((string) ($product->getAttribute('summary') ?? ''));

        return $this->developmentProduct(
            slug: $slug,
            name: $name,
            lifecycle: 'roadmap',
            lifecycleLabel: 'Status',
            eyebrow: $slug === KmjProductCatalog::AUTONOMOUS_IDE_SLUG ? 'Cloud development environment' : 'KMJ TECHNO product catalog',
            headline: $slug === KmjProductCatalog::AUTONOMOUS_IDE_SLUG ? 'Explore a cloud workspace for AI-assisted coding.' : $name,
            summary: $summary !== '' ? $summary : ($slug === KmjProductCatalog::AUTONOMOUS_IDE_SLUG
                ? 'KMJ Autonomous Cloud IDE is a cloud development project for teams exploring how to write, review and test code with AI assistance.'
                : 'Product information is being prepared by KMJ TECHNO.'),
            status: 'Listed by KMJ TECHNO. A release is not yet verified.',
            proof: [
                [
                    'title' => 'Listed by KMJ TECHNO',
                    'detail' => 'KMJ TECHNO added this product to its catalogue.',
                    'state' => 'platform-verified',
                ],
                [
                    'title' => 'Listing is not access',
                    'detail' => 'Being listed does not include purchase, licences or downloads.',
                    'state' => 'fail-closed',
                ],
            ],
        );
    }

    private function categoryForSlug(string $slug): string
    {
        return match ($slug) {
            CloudOSProductCatalog::SLUG,
            KmjProductCatalog::CLOUD_NEXUS_SLUG => 'Platform & Infrastructure',
            KmjProductCatalog::FORGE_SLUG,
            KmjProductCatalog::AGENT_SLUG => 'Engineering & Automation',
            KmjProductCatalog::CALIBRATION_SLUG => 'Calibration & Vision Systems',
            KmjProductCatalog::CONNECT_SLUG,
            KmjProductCatalog::OMNIDESK_SLUG,
            KmjProductCatalog::CODEBRIDGE_SLUG => 'Secure Access & Connectivity',
            KmjProductCatalog::LICENSING_HUB_SLUG => 'Commerce & Licensing',
            KmjProductCatalog::CREATIVE_STUDIO_SLUG,
            KmjProductCatalog::CINEMA_PLATFORM_SLUG,
            KmjProductCatalog::DOME_SLUG,
            KmjProductCatalog::CINEMA_PLAYER_SLUG,
            KmjProductCatalog::IMMERSIVE_CINEMA_SUITE_SLUG => 'Media & Immersive Experience',
            default => 'KMJ TECHNO Products',
        };
    }

    /**
     * @param  array<string, mixed>  $presented
     * @return array<string, mixed>
     */
    private function applyManagement(Product $product, array $presented): array
    {
        $lifecycle = (string) $product->getAttribute('lifecycle');
        $lifecycleLabel = match ($lifecycle) {
            'available' => 'Available',
            'preview' => 'Preview',
            'research' => 'Research',
            'planned' => 'Planned',
            default => $presented['lifecycle_label'],
        };
        $summary = trim((string) ($product->getAttribute('summary') ?? ''));
        $imagePath = trim((string) ($product->getAttribute('image_path') ?? ''));

        $presented['lifecycle'] = $lifecycle !== '' ? $lifecycle : $presented['lifecycle'];
        $presented['lifecycle_label'] = $lifecycleLabel;
        $content = (array) ($product->getAttribute('content') ?? []);
        $presented['name'] = (string) $product->getAttribute('name');
        if (trim((string) ($content['headline'] ?? '')) !== '') {
            $presented['headline'] = $content['headline'];
        }
        $presented['content'] = array_intersect_key($content, array_flip(['description', 'features', 'faqs', 'banner_path', 'image_alt', 'offering_type']));
        $presented['summary'] = $summary !== '' ? $summary : $presented['summary'];
        $presented['image_path'] = $imagePath !== '' ? $imagePath : null;
        $presented['sort_order'] = (int) $product->getAttribute('sort_order');
        $presented['licensing_enabled'] = (bool) $product->getAttribute('licensing_enabled');

        return $presented;
    }

    /**
     * @return array<string, mixed>
     */
    private function cloudOS(Product $product): array
    {
        $purchaseEnabled = (string) $product->getAttribute('status') === 'active'
            && (bool) $product->getAttribute('purchase_enabled')
            && EntitlementPolicy::query()
                ->where('product_id', $product->getKey())
                ->where('code', CloudOSProductCatalog::POLICY_CODE)
                ->where('capability', CloudOSProductCatalog::CAPABILITY)
                ->where('status', 'active')
                ->exists();

        return [
            'slug' => CloudOSProductCatalog::SLUG,
            'name' => CloudOSProductCatalog::NAME,
            'lifecycle' => $purchaseEnabled ? 'active' : 'unavailable',
            'lifecycle_label' => $purchaseEnabled ? 'Available' : 'Planned',
            'purchase_enabled' => $purchaseEnabled,
            'eyebrow' => 'Cloud operating platform',
            'headline' => 'Manage cloud access, plans and licences in one account.',
            'summary' => 'KMJ CloudOS gives teams a single place to request cloud access, check their plan and review licence details. Compare plans and see how access works.',
            'truth' => [
                'status' => $purchaseEnabled
                    ? 'CloudOS is available now.'
                    : 'CloudOS is not on sale right now.',
            ],
            'proof' => [
                [
                    'title' => 'Access you can check',
                    'detail' => 'Your CloudOS access is recorded against your KMJ account or organization and shown in My Services.',
                    'state' => 'repository-verified',
                ],
                [
                    'title' => 'No surprise charges',
                    'detail' => 'Nothing is charged automatically. Paid access starts only after KMJ confirms your payment.',
                    'state' => 'repository-verified',
                ],
                [
                    'title' => 'A safe demo',
                    'detail' => 'The demo on this page uses sample events and never touches live systems.',
                    'state' => 'simulation',
                ],
            ],
            'demo' => [
                'kind' => 'cloudos',
                'simulation' => true,
                'label' => 'Interactive workflow simulation',
                'steps' => [
                    ['key' => 'monitor', 'label' => 'Monitor', 'detail' => 'Look at a sample service health snapshot.'],
                    ['key' => 'validate', 'label' => 'Validate', 'detail' => 'Review sample readiness checks.'],
                    ['key' => 'deploy', 'label' => 'Deploy', 'detail' => 'Preview a simulated deployment.'],
                    ['key' => 'verify', 'label' => 'Verify', 'detail' => 'Check the sample result and the rollback point.'],
                ],
            ],
            'cta' => [
                'primary' => 'Launch virtual demo',
                'secondary' => $purchaseEnabled ? 'Request access' : 'Unavailable',
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function calibration(): array
    {
        return [
            'slug' => KmjProductCatalog::CALIBRATION_SLUG,
            'name' => KmjProductCatalog::CALIBRATION_NAME,
            'lifecycle' => 'development-preview',
            'lifecycle_label' => 'Preview',
            'purchase_enabled' => false,
            'eyebrow' => 'Projector calibration software',
            'headline' => 'Follow a projector calibration from capture to results.',
            'summary' => 'KMJ Calibration Pro simulates camera-based projector calibration. Try setup, pattern capture and geometry checks with sample data before working on site.',
            'truth' => [
                'physical_capability_certified' => false,
                'status' => 'The C++ foundation builds. Physical calibration is not yet certified.',
            ],
            'proof' => [
                [
                    'title' => 'Native C++ foundation',
                    'detail' => 'Built with C++23 and CMake, and checked in both debug and release builds.',
                    'state' => 'repository-verified',
                ],
                [
                    'title' => 'No false success',
                    'detail' => 'Parts that are not finished report that, instead of claiming a result.',
                    'state' => 'repository-verified',
                ],
                [
                    'title' => 'Guided product experience',
                    'detail' => 'The demo explains the Setup, Capture, Analyze and Results steps. It produces no real measurement.',
                    'state' => 'simulation',
                ],
            ],
            'demo' => [
                'kind' => 'calibration',
                'simulation' => true,
                'label' => 'Interactive workflow simulation',
                'steps' => [
                    ['key' => 'setup', 'label' => 'Setup', 'detail' => 'Choose which device is the projector and which is the camera.'],
                    ['key' => 'capture', 'label' => 'Capture', 'detail' => 'See the order of the light patterns that are captured.'],
                    ['key' => 'analyze', 'label' => 'Analyze', 'detail' => 'See how the matching and geometry checks fit together.'],
                    ['key' => 'results', 'label' => 'Results', 'detail' => 'Review a sample result, clearly marked as not certified.'],
                ],
            ],
            'cta' => [
                'primary' => 'Launch virtual demo',
                'secondary' => 'Preview',
            ],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function forge(): array
    {
        return $this->developmentProduct(
            slug: KmjProductCatalog::FORGE_SLUG,
            name: KmjProductCatalog::FORGE_NAME,
            lifecycle: 'early-development',
            lifecycleLabel: 'Research',
            eyebrow: 'AI software engineering framework',
            headline: 'Make code changes easier to review and verify.',
            summary: 'KMJ Forge is an open-source framework for AI-assisted development. It connects planning, code changes, tests and review across languages.',
            status: 'KMJ Forge is in early development. It is not a finished commercial product.',
            proof: [
                [
                    'title' => 'Open-source foundation',
                    'detail' => 'A Python package with a command line tool, tests, adapters and a versioned roadmap.',
                    'state' => 'repository-verified',
                ],
                [
                    'title' => 'Works with your choice of AI',
                    'detail' => 'The roadmap does not tie Forge to one model, provider, editor, language or platform.',
                    'state' => 'roadmap-verified',
                ],
                [
                    'title' => 'Not on sale',
                    'detail' => 'Paid access stays off while Forge is in early development.',
                    'state' => 'fail-closed',
                ],
            ],
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function connect(): array
    {
        return $this->developmentProduct(
            slug: KmjProductCatalog::CONNECT_SLUG,
            name: KmjProductCatalog::CONNECT_NAME,
            lifecycle: 'planned',
            lifecycleLabel: 'Planned',
            eyebrow: 'Account-based remote access',
            headline: 'Plan remote access around a KMJ account.',
            summary: 'KMJ Connect is a planned remote desktop product for teams that want to use their KMJ account to manage access to a remote computer.',
            status: 'KMJ Connect is planned. Download and purchase are off until a release is verified.',
            proof: [
                [
                    'title' => 'On the roadmap',
                    'detail' => 'KMJ Connect is planned to use the same account and licences as other KMJ products.',
                    'state' => 'roadmap-verified',
                ],
                [
                    'title' => 'Quality checks before launch',
                    'detail' => 'It will go on sale only after licensing and measured performance checks pass.',
                    'state' => 'roadmap-verified',
                ],
                [
                    'title' => 'Only real evidence',
                    'detail' => 'No app screenshots, speed figures or downloads are shown until they exist.',
                    'state' => 'fail-closed',
                ],
            ],
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function omniDesk(): array
    {
        return $this->developmentProduct(
            slug: KmjProductCatalog::OMNIDESK_SLUG,
            name: KmjProductCatalog::OMNIDESK_NAME,
            lifecycle: 'pre-alpha',
            lifecycleLabel: 'Pre-alpha',
            eyebrow: 'Windows remote desktop support',
            headline: 'Help a colleague troubleshoot a Windows PC remotely.',
            summary: 'KMJ OmniDesk is a Windows remote desktop tool for support teams. The unsigned GitHub evaluation needs two-PC testing. Paid plans are unavailable.',
            status: 'The Windows evaluation build is available on GitHub. Publisher verification and multi-PC testing are pending. Paid plans are unavailable.',
            proof: [
                [
                    'title' => 'Direct connection first',
                    'detail' => 'Screen and audio are designed to travel directly between devices when the network allows it.',
                    'state' => 'repository-verified',
                ],
                [
                    'title' => 'Measured, not promised',
                    'detail' => 'Speed, bandwidth and reconnect behaviour will be published only after they are measured.',
                    'state' => 'repository-verified',
                ],
                [
                    'title' => 'One KMJ account',
                    'detail' => 'Trials and plans are designed to be managed from your KMJ account.',
                    'state' => 'architecture-locked',
                ],
            ],
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function codeBridge(): array
    {
        return $this->developmentProduct(
            slug: KmjProductCatalog::CODEBRIDGE_SLUG,
            name: KmjProductCatalog::CODEBRIDGE_NAME,
            lifecycle: 'preview',
            lifecycleLabel: 'Preview',
            eyebrow: 'AI coding bridge for repositories (v5.0.0)',
            headline: 'Connect ChatGPT, Claude, Gemini, Cursor and VS Code to authorised projects.',
            summary: 'KMJ CodeBridge v5.0.0 connects ChatGPT, Claude, Gemini, Cursor and VS Code to authorised projects with scoped code, test and task tools.',
            status: 'KMJ CodeBridge v5.0.0 developer preview is live on GitHub and at /connect. Paid access is not on sale yet.',
            proof: [
                [
                    'title' => 'Separate from our website',
                    'detail' => 'A separate gateway and agent do the work. Your development tasks do not run inside this website.',
                    'state' => 'repository-verified',
                ],
                [
                    'title' => 'Universal 1-command connect',
                    'detail' => 'Sign in at /connect for 1-command MCP setup across ChatGPT, Claude, Gemini, Cursor, Windsurf and VS Code.',
                    'state' => 'platform-verified',
                ],
                [
                    'title' => 'Paid plans not on sale',
                    'detail' => 'The open-source v5.0.0 developer preview is available on GitHub; paid plans stay off until billing checks are complete.',
                    'state' => 'fail-closed',
                ],
            ],
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function cloudNexus(): array
    {
        return $this->developmentProduct(
            slug: KmjProductCatalog::CLOUD_NEXUS_SLUG,
            name: KmjProductCatalog::CLOUD_NEXUS_NAME,
            lifecycle: 'development',
            lifecycleLabel: 'Research',
            eyebrow: 'Development environment',
            headline: 'Bring development and operations into one workspace.',
            summary: 'KMJ Cloud Nexus is a Code-OSS-based development environment in research for engineers who build and operate KMJ systems.',
            status: 'KMJ Cloud Nexus is under development. There is no public release yet.',
            proof: [
                [
                    'title' => 'A separate product',
                    'detail' => 'Cloud Nexus is kept apart from this website and does not get open access to its database.',
                    'state' => 'roadmap-verified',
                ],
                [
                    'title' => 'Built on Code-OSS',
                    'detail' => 'The editor is based on the Code-OSS workbench and is still being developed.',
                    'state' => 'repository-observed',
                ],
                [
                    'title' => 'Not released',
                    'detail' => 'No download or paid access is offered until a release is verified.',
                    'state' => 'fail-closed',
                ],
            ],
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function agent(): array
    {
        return $this->developmentProduct(
            slug: KmjProductCatalog::AGENT_SLUG,
            name: KmjProductCatalog::AGENT_NAME,
            lifecycle: 'development',
            lifecycleLabel: 'Research',
            eyebrow: 'AI coding agent',
            headline: 'Take a coding task from inspection to verification.',
            summary: 'KMJ Agent is an AI coding project for developers. Its intended workflow examines a codebase, proposes changes and checks the result with tests.',
            status: 'KMJ Agent is under development. There is no public release yet.',
            proof: [
                [
                    'title' => 'Its own product',
                    'detail' => 'KMJ Agent is a software engineering agent, not just an editor or command line add-on.',
                    'state' => 'repository-verified',
                ],
                [
                    'title' => 'Being built now',
                    'detail' => 'Work covers a desktop app, a background service, approvals and change review.',
                    'state' => 'repository-observed',
                ],
                [
                    'title' => 'Not on sale',
                    'detail' => 'No download or paid access is offered until a release is verified.',
                    'state' => 'fail-closed',
                ],
            ],
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function creativeStudio(): array
    {
        return $this->developmentProduct(
            slug: KmjProductCatalog::CREATIVE_STUDIO_SLUG,
            name: KmjProductCatalog::CREATIVE_STUDIO_NAME,
            lifecycle: 'roadmap',
            lifecycleLabel: 'Planned',
            eyebrow: 'Video and audio production',
            headline: 'Turn a script into a visual and audio production plan.',
            summary: 'KMJ Creative Studio is a planned production workspace for creators who want to develop images, video, voice and sound from the same script.',
            status: 'KMJ Creative Studio is planned. There is no release yet.',
            proof: [
                [
                    'title' => 'On the roadmap',
                    'detail' => 'It is defined as a separate KMJ TECHNO product.',
                    'state' => 'roadmap-verified',
                ],
                [
                    'title' => 'One KMJ account',
                    'detail' => 'It is planned to use your KMJ account and the shared platform services.',
                    'state' => 'roadmap-verified',
                ],
                [
                    'title' => 'Only real evidence',
                    'detail' => 'Downloads and performance figures appear only after the product exists.',
                    'state' => 'fail-closed',
                ],
            ],
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function cinemaPlatform(): array
    {
        return [
            ...$this->developmentProduct(
                slug: KmjProductCatalog::CINEMA_PLATFORM_SLUG,
                name: KmjProductCatalog::CINEMA_PLATFORM_NAME,
                lifecycle: 'development',
                lifecycleLabel: 'Active development',
                eyebrow: 'Motion cinema control',
                headline: 'Bring film, seat motion and effects into sync.',
                summary: 'KMJ Cinema Platform is being developed to coordinate playback, motion and effects in immersive cinemas from 5D to 16D, including 5DX.',
                status: 'Under development. The formats listed are on the roadmap. It is not on sale yet.',
                proof: [
                    [
                        'title' => 'One product, one licence system',
                        'detail' => 'Every format uses the same product account and licensing.',
                        'state' => 'platform-verified',
                    ],
                    [
                        'title' => 'Formats, not separate products',
                        'detail' => '5D, 7D, 9D, 12D, 14D, 16D and 5DX are setups of the same platform.',
                        'state' => 'roadmap-verified',
                    ],
                    [
                        'title' => 'Not released',
                        'detail' => 'No download or purchase is offered until a release is accepted.',
                        'state' => 'fail-closed',
                    ],
                ],
            ),
            'variants' => KmjProductCatalog::CINEMA_VARIANTS,
            'family' => 'KMJ Cinema & Immersive Systems',
        ];
    }

    /**
     * @param  array<int, array<string, string>>  $proof
     * @param  array<array-key, mixed>  $variants
     * @return array<string, mixed>
     */
    private function developmentProduct(
        string $slug,
        string $name,
        string $lifecycle,
        string $lifecycleLabel,
        string $eyebrow,
        string $headline,
        string $summary,
        string $status,
        array $proof,
        array $variants = [],
    ): array {
        return [
            'slug' => $slug,
            'name' => $name,
            'lifecycle' => $lifecycle,
            'lifecycle_label' => $lifecycleLabel,
            'purchase_enabled' => false,
            'eyebrow' => $eyebrow,
            'headline' => $headline,
            'summary' => $summary,
            'truth' => [
                'status' => $status,
            ],
            'proof' => $proof,
            'variants' => $variants,
            'demo' => [
                'kind' => 'none',
                'simulation' => false,
                'label' => 'No public demo yet',
                'steps' => [],
            ],
            'cta' => [
                'primary' => 'View product status',
                'secondary' => $lifecycleLabel,
            ],
        ];
    }
}
