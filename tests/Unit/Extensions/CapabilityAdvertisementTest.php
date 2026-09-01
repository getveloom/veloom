<?php

declare(strict_types=1);

namespace Veloom\Tests\Unit\Extensions;

use PHPUnit\Framework\Attributes\Test;
use Veloom\Extensions\CapabilityAdvertisement;
use Veloom\Stubs\WordPressState;
use Veloom\Tests\Unit\veloomTestCase;

/**
 * Tests for third-party extension capability registration.
 */
final class CapabilityAdvertisementTest extends veloomTestCase
{
    private CapabilityAdvertisement $adv;

    protected function setUp(): void
    {
        parent::setUp();
        $this->adv = new CapabilityAdvertisement();
    }

    #[Test]
    public function registersManifestWithDefaults(): void
    {
        $this->adv->register([
            'plugin_slug'  => 'my-acf',
            'name'         => 'My ACF',
            'version'      => '1.0.0',
            'capabilities' => ['field_provider'],
        ]);

        $all = $this->adv->all();
        $this->assertArrayHasKey('my-acf', $all);
        $this->assertSame('My ACF', $all['my-acf']['name']);
        // Unspecified optional keys are filled with defaults.
        $this->assertSame('', $all['my-acf']['author']);
        $this->assertSame('', $all['my-acf']['settings_key']);
    }

    #[Test]
    public function ignoresRegistrationWithoutSlug(): void
    {
        $this->adv->register(['name' => 'No Slug']);
        $this->assertSame([], $this->adv->all());
    }

    #[Test]
    public function laterRegistrationOverwritesSameSlug(): void
    {
        $this->adv->register(['plugin_slug' => 'x', 'name' => 'Old', 'version' => '1.0.0']);
        $this->adv->register(['plugin_slug' => 'x', 'name' => 'New', 'version' => '2.0.0']);

        $this->assertCount(1, $this->adv->all());
        $this->assertSame('New', $this->adv->all()['x']['name']);
    }

    #[Test]
    public function withCapabilityFiltersByDeclaredCapability(): void
    {
        $this->adv->register(['plugin_slug' => 'a', 'name' => 'A', 'capabilities' => ['field_provider', 'seo_provider']]);
        $this->adv->register(['plugin_slug' => 'b', 'name' => 'B', 'capabilities' => ['cdn_provider']]);
        $this->adv->register(['plugin_slug' => 'c', 'name' => 'C', 'capabilities' => ['field_provider']]);

        $fieldProviders = $this->adv->withCapability('field_provider');
        $this->assertSame(['a', 'c'], array_keys($fieldProviders));

        $this->assertSame([], $this->adv->withCapability('nonexistent'));
    }

    #[Test]
    public function dispatchFiresRegisterExtensionAction(): void
    {
        $fired = 0;
        WordPressState::$actionCallbacks['veloom/register_extension'][] = [
            'callback'     => static function ($adv) use (&$fired): void {
                $fired++;
            },
            'priority'     => 10,
            'acceptedArgs' => 1,
        ];

        $this->adv->dispatch();

        $this->assertSame(1, $fired);
    }
}
