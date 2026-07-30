<?php

declare(strict_types=1);

namespace Blockshift\Tests\Unit\Fields;

use Blockshift\Fields\CarbonFieldsProvider;
use Blockshift\Fields\Cmb2Provider;
use Blockshift\Fields\FieldValueNormalizer;
use Blockshift\Fields\MetaBoxProvider;
use Blockshift\Stubs\WordPressState;
use Blockshift\Tests\Unit\BlockshiftTestCase;

final class CustomFieldProvidersTest extends BlockshiftTestCase
{
    public function testMetaBoxProviderExposesNonPrivateMeta(): void
    {
        $settings = $this->settings(['enable_metabox' => 1]);
        $provider = new MetaBoxProvider($settings, new FieldValueNormalizer());

        WordPressState::$postMeta[1] = [
            'banner_headline' => ['Hero Headline'],
            '_edit_lock' => ['1700000000:1'],
            '_yoast_wpseo_title' => ['Hidden'],
        ];

        $fields = $provider->fieldsForPost(1);

        self::assertNotNull($fields);
        self::assertArrayHasKey('banner_headline', $fields);
        self::assertArrayNotHasKey('_edit_lock', $fields);
        self::assertArrayNotHasKey('_yoast_wpseo_title', $fields);
        self::assertSame('Hero Headline', $fields['banner_headline']);
    }

    public function testMetaBoxProviderReturnsNullWhenDisabled(): void
    {
        $settings = $this->settings(['enable_metabox' => 0]);
        $provider = new MetaBoxProvider($settings, new FieldValueNormalizer());

        WordPressState::$postMeta[2] = ['banner_headline' => ['Headline']];

        self::assertNull($provider->fieldsForPost(2));
    }

    public function testCmb2ProviderDetectsCmb2PrefixedKeysAndStripsPrefix(): void
    {
        $settings = $this->settings(['enable_cmb2' => 1]);
        $provider = new Cmb2Provider($settings, new FieldValueNormalizer());

        WordPressState::$postMeta[3] = [
            '_cmb2_banner_title' => ['Promo'],
            '_cmb2_subtitle' => ['Subtitle'],
            'unrelated' => ['ignore'],
        ];

        $fields = $provider->fieldsForPost(3);

        self::assertNotNull($fields);
        self::assertArrayHasKey('banner_title', $fields);
        self::assertArrayHasKey('subtitle', $fields);
        self::assertArrayNotHasKey('unrelated', $fields);
        self::assertSame('Promo', $fields['banner_title']);
    }

    public function testCmb2ProviderAcceptsRegisteredKeyList(): void
    {
        $settings = $this->settings(['enable_cmb2' => 1]);
        $provider = new Cmb2Provider($settings, new FieldValueNormalizer());

        WordPressState::$postMeta[4] = [
            'cta_url' => ['https://example.com/cta'],
        ];

        add_filter(
            'blockshift/cmb2_field_keys',
            static fn (array $keys): array => ['cta_url']
        );

        $fields = $provider->fieldsForPost(4);

        self::assertNotNull($fields);
        self::assertArrayHasKey('cta_url', $fields);
        self::assertSame('https://example.com/cta', $fields['cta_url']);

        remove_all_filters('blockshift/cmb2_field_keys');
    }

    public function testCarbonFieldsProviderExposesCarbonPrefixedKeys(): void
    {
        $settings = $this->settings(['enable_carbon_fields' => 1]);
        $provider = new CarbonFieldsProvider($settings, new FieldValueNormalizer());

        WordPressState::$postMeta[5] = [
            '_carbon_header' => ['Carbon Header'],
            'other' => ['ignored'],
        ];

        $fields = $provider->fieldsForPost(5);

        self::assertNotNull($fields);
        self::assertArrayHasKey('header', $fields);
        self::assertArrayNotHasKey('other', $fields);
    }

    public function testFieldProvidersReturnNullWhenNoRelevantMeta(): void
    {
        $settings = $this->settings([
            'enable_metabox' => 1,
            'enable_cmb2' => 1,
            'enable_carbon_fields' => 1,
        ]);

        $metaBox = new MetaBoxProvider($settings, new FieldValueNormalizer());
        $cmb2 = new Cmb2Provider($settings, new FieldValueNormalizer());
        $carbon = new CarbonFieldsProvider($settings, new FieldValueNormalizer());

        WordPressState::$postMeta[10] = [];

        self::assertNull($metaBox->fieldsForPost(10));
        self::assertNull($cmb2->fieldsForPost(10));
        self::assertNull($carbon->fieldsForPost(10));
    }
}
