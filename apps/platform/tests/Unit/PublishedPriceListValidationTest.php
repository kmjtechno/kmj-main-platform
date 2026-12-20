<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Services\Commerce\PublishedPriceList;
use PHPUnit\Framework\TestCase;

final class PublishedPriceListValidationTest extends TestCase
{
    private function book(array $plans): string
    {
        return json_encode([
            'version' => 'test.1',
            'currency' => 'INR',
            'tax' => 'plus_gst',
            'checkout_enabled' => false,
            'products' => ['kmj-omnidesk' => $plans],
        ], JSON_THROW_ON_ERROR);
    }

    public function test_valid_free_paid_and_quote_plans_preserve_exact_snapshot(): void
    {
        $plans = [
            ['name' => 'Personal', 'monthly_minor' => 0, 'unit' => 'user'],
            ['name' => 'Team', 'monthly_minor' => 39900, 'annual_minor' => 399000, 'unit' => 'user', 'minimum_units' => 3],
            ['name' => 'Site pilot', 'quote_from_minor' => 999900, 'unit' => 'site'],
        ];
        $raw = $this->book($plans);

        self::assertSame([
            'plans' => $plans,
            'pricebook_version' => 'test.1',
            'pricebook_sha256' => hash('sha256', $raw),
        ], (new PublishedPriceList)->fromJson($raw, 'kmj-omnidesk'));
    }

    public function test_current_published_product_offers_remain_compatible(): void
    {
        $raw = file_get_contents(dirname(__DIR__, 2).'/resources/pricing/published-prices.json');
        self::assertIsString($raw);
        $book = json_decode($raw, true, 512, JSON_THROW_ON_ERROR);
        self::assertFalse($book['checkout_enabled']);
        $prices = new PublishedPriceList;

        foreach (['kmj-omnidesk', 'kmj-calibration-pro', 'kmj-codebridge'] as $slug) {
            self::assertArrayHasKey($slug, $book['products']);
            self::assertSame([
                'plans' => $book['products'][$slug],
                'pricebook_version' => $book['version'],
                'pricebook_sha256' => hash('sha256', $raw),
            ], $prices->fromJson($raw, $slug));
        }
    }

    public function test_invalid_plan_invalidates_the_whole_product_offer(): void
    {
        $valid = ['name' => 'Solo', 'monthly_minor' => 14900, 'unit' => 'user'];
        $invalid = [
            'not-a-plan',
            ['name' => 'Missing price', 'unit' => 'user'],
            ['name' => 'Wrong type', 'monthly_minor' => '14900', 'unit' => 'user'],
            ['name' => 'Negative', 'monthly_minor' => -1, 'unit' => 'user'],
            ['name' => 'Mixed', 'monthly_minor' => 100, 'quote_from_minor' => 200, 'unit' => 'site'],
            ['name' => 'Invalid quote', 'quote_from_minor' => 0, 'unit' => 'site'],
            ['name' => 'Invalid minimum', 'monthly_minor' => 100, 'unit' => 'user', 'minimum_units' => null],
            ['name' => 'Blank unit', 'monthly_minor' => 100, 'unit' => ' '],
            ['name' => 'Solo', 'monthly_minor' => 200, 'unit' => 'user'],
        ];
        $prices = new PublishedPriceList;

        foreach ($invalid as $plan) {
            self::assertNull($prices->fromJson($this->book([$valid, $plan]), 'kmj-omnidesk'));
        }

        self::assertNull($prices->fromJson($this->book(['named' => $valid]), 'kmj-omnidesk'));
        self::assertNull($prices->fromJson('{broken', 'kmj-omnidesk'));
    }
}
