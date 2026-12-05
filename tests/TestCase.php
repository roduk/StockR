<?php

namespace Tests;

use App\Support\Settings;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Livewire\Features\SupportTesting\Testable;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // Settings are held in a static between requests; start each test clean.
        Settings::forget();

        // ->assertToast('Saved') checks the last action sent a toast containing the text.
        Testable::macro('assertToast', function (string $text) {
            /** @var Testable $this */
            return $this->assertDispatched('toast', fn ($event, $params) => str_contains($params['message'] ?? '', $text));
        });
    }
}
