<?php

declare(strict_types=1);

namespace Tests\Feature\Security;

use Illuminate\Support\Facades\Validator;
use Tests\TestCase;

final class LaravelWildcardEmptyKeyValidationTest extends TestCase
{
    public function test_empty_array_key_cannot_skip_required_wildcard_field(): void
    {
        $validator = Validator::make([
            'items' => ['' => ['name' => null]],
        ], [
            'items' => ['required', 'array'],
            'items.*.name' => ['required', 'string'],
        ]);

        self::assertTrue($validator->fails());
    }

    public function test_empty_array_key_cannot_skip_required_missing_nested_field(): void
    {
        $validator = Validator::make([
            'items' => ['' => []],
        ], [
            'items' => ['required', 'array'],
            'items.*.name' => ['required', 'string'],
        ]);

        self::assertTrue($validator->fails());
    }

    public function test_valid_empty_key_item_still_follows_wildcard_validation(): void
    {
        $validator = Validator::make([
            'items' => ['' => ['name' => 'Allowed']],
        ], [
            'items' => ['required', 'array'],
            'items.*.name' => ['required', 'string'],
        ]);

        self::assertTrue($validator->passes());
    }
}
