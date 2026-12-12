<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Services\ProductStudio\FreeCloudProductDraftGenerator;
use App\Services\ProductStudio\FreeTierCloudArtworkGenerator;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Tests\TestCase;

final class ProductStudioLegacyTransportIsolationTest extends TestCase
{
    public function test_retired_direct_text_and_image_transports_cannot_run_in_production(): void
    {
        config([
            'product_studio.modelfabric.enabled' => false,
            'product_studio.text.enabled' => true,
            'product_studio.text.api_key' => 'never-use-legacy-in-prod',
            'product_studio.text.model' => 'vendor/model:free',
            'product_studio.image.enabled' => true,
            'product_studio.image.free_account_attested' => true,
            'product_studio.image.account_id' => str_repeat('a', 32),
            'product_studio.image.api_token' => 'never-use-legacy-image-in-prod',
        ]);
        Http::fake();
        $previous = app()->environment();

        try {
            app()->detectEnvironment(static fn (): string => 'production');

            $generator = app(FreeCloudProductDraftGenerator::class);
            self::assertFalse($generator->configured('text'));
            self::assertFalse($generator->configured('image'));
            self::assertFalse($generator->configuration()['text_configured']);
            self::assertFalse($generator->configuration()['image_configured']);

            try {
                $generator->draft('Public Product', 'developer', 'Public facts');
                self::fail('Legacy direct provider drafting must be denied.');
            } catch (RuntimeException $error) {
                self::assertSame('NO_FREE_ROUTE_AVAILABLE', $error->getMessage());
            }
            try {
                app(FreeTierCloudArtworkGenerator::class)->generate(
                    'Illustrative camera calibration scene', 'photo',
                );
                self::fail('Legacy direct artwork must be denied.');
            } catch (RuntimeException $error) {
                self::assertSame('MODELFABRIC_ONLY_IMAGE_ROUTE_REQUIRED', $error->getMessage());
            }
            Http::assertNothingSent();
        } finally {
            app()->detectEnvironment(static fn (): string => $previous);
        }
    }
}
