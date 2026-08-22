<?php

declare(strict_types=1);

namespace TypeBlock\Tests\Unit\Deployment;

use TypeBlock\Deployment\DeploymentConditionEvaluator;
use TypeBlock\Deployment\DeploymentManager;
use TypeBlock\Deployment\Providers\DeploymentProviderInterface;
use TypeBlock\Tests\Unit\TypeBlockTestCase;

/**
 * @covers \TypeBlock\Deployment\DeploymentManager
 * @covers \TypeBlock\Deployment\DeploymentConditionEvaluator
 */
final class DeploymentManagerTest extends TypeBlockTestCase
{
    // ------------------------------------------------------------------
    // Stubs
    // ------------------------------------------------------------------

    private function makeProvider(
        string $name,
        bool $configured = true,
        bool $triggerSuccess = true,
        string $deployId = 'deploy-123',
    ): DeploymentProviderInterface {
        return new class ($name, $configured, $triggerSuccess, $deployId) implements DeploymentProviderInterface {
            public function __construct(
                private string $providerName,
                private bool $isConfiguredFlag,
                private bool $triggerSuccessFlag,
                private string $deployIdValue,
            ) {}

            public function name(): string    { return $this->providerName; }
            public function label(): string   { return ucfirst($this->providerName); }
            public function isConfigured(): bool { return $this->isConfiguredFlag; }

            public function trigger(array $options = []): array
            {
                return [
                    'triggered'  => $this->triggerSuccessFlag,
                    'deploy_id'  => $this->triggerSuccessFlag ? $this->deployIdValue : null,
                    'url'        => null,
                    'message'    => $this->triggerSuccessFlag ? 'OK' : 'Failed',
                ];
            }

            public function triggerPreview(array $options = []): array
            {
                return [
                    'triggered'   => $this->triggerSuccessFlag,
                    'deploy_id'   => $this->deployIdValue,
                    'preview_url' => 'https://preview.example.com',
                    'message'     => 'Preview triggered',
                ];
            }

            public function status(?string $deployId = null): array
            {
                return ['state' => 'ready', 'url' => 'https://example.com', 'created_at' => null, 'duration_ms' => 1200, 'deploy_id' => $deployId ?? $this->deployIdValue];
            }
        };
    }

    private function manager(
        array $providers = [],
        array $settingsOverrides = [],
    ): DeploymentManager {
        $settings  = $this->settings($settingsOverrides);
        $evaluator = new DeploymentConditionEvaluator($settings);

        return new DeploymentManager($settings, $evaluator, ...$providers);
    }

    // ------------------------------------------------------------------
    // targets()
    // ------------------------------------------------------------------

    public function testTargetsListsAllProviders(): void
    {
        $manager = $this->manager([
            $this->makeProvider('vercel'),
            $this->makeProvider('netlify', configured: false),
        ]);

        $targets = $manager->targets();

        self::assertCount(2, $targets);
        self::assertSame('vercel', $targets[0]['name']);
        self::assertTrue($targets[0]['configured']);
        self::assertSame('netlify', $targets[1]['name']);
        self::assertFalse($targets[1]['configured']);
    }

    // ------------------------------------------------------------------
    // trigger()
    // ------------------------------------------------------------------

    public function testTriggerFiresConfiguredProvider(): void
    {
        $manager = $this->manager([
            $this->makeProvider('vercel', configured: true, triggerSuccess: true),
        ], ['deploy_skip_draft_changes' => false]);

        $result = $manager->trigger('vercel', ['force' => true]);

        self::assertTrue($result['triggered']);
        self::assertArrayHasKey('vercel', $result['results']);
        self::assertTrue($result['results']['vercel']['triggered']);
        self::assertSame('deploy-123', $result['results']['vercel']['deploy_id']);
    }

    public function testTriggerSkipsUnconfiguredProvider(): void
    {
        $manager = $this->manager([
            $this->makeProvider('netlify', configured: false),
        ]);

        $result = $manager->trigger('netlify', ['force' => true]);

        self::assertFalse($result['triggered']);
    }

    public function testTriggerAllFiresEveryConfiguredProvider(): void
    {
        $manager = $this->manager([
            $this->makeProvider('vercel'),
            $this->makeProvider('netlify'),
        ]);

        $result = $manager->trigger('all', ['force' => true]);

        self::assertTrue($result['triggered']);
        self::assertCount(2, $result['results']);
    }

    public function testTriggerRespectsDebounce(): void
    {
        $manager = $this->manager([
            $this->makeProvider('vercel'),
        ], ['deploy_debounce_seconds' => 60]);

        // P0 #12 fix: first call must NOT use force:true — that bypasses
        // recordDeployAttempt() and prevents the debounce transient from being set.
        $manager->trigger('vercel'); // normal trigger — sets debounce transient
        // Second call — within debounce window — should be suppressed.
        $result = $manager->trigger('vercel');

        self::assertFalse($result['triggered']);
        self::assertSame('debounce_window', $result['reason']);
    }

    public function testTriggerForceBypassesDebounce(): void
    {
        $manager = $this->manager([
            $this->makeProvider('vercel'),
        ], ['deploy_debounce_seconds' => 60]);

        $manager->trigger('vercel');
        $result = $manager->trigger('vercel', ['force' => true]);

        self::assertTrue($result['triggered']);
        self::assertSame('forced', $result['reason']);
    }

    // ------------------------------------------------------------------
    // status()
    // ------------------------------------------------------------------

    public function testStatusReturnsProviderStatus(): void
    {
        $manager = $this->manager([$this->makeProvider('vercel')]);
        $status  = $manager->status('vercel', 'deploy-123');

        self::assertSame('ready', $status['state']);
        self::assertSame('deploy-123', $status['deploy_id']);
    }

    public function testStatusReturnsUnknownForMissingProvider(): void
    {
        $manager = $this->manager([]);
        $status  = $manager->status('nonexistent');

        self::assertSame('unknown', $status['state']);
        self::assertArrayHasKey('error', $status);
    }

    // ------------------------------------------------------------------
    // triggerPreview()
    // ------------------------------------------------------------------

    public function testTriggerPreviewReturnsPreviewUrl(): void
    {
        $manager = $this->manager([$this->makeProvider('vercel')]);
        $result  = $manager->triggerPreview('vercel', ['branch' => 'preview']);

        self::assertTrue($result['triggered']);
        self::assertSame('https://preview.example.com', $result['preview_url']);
    }

    // ------------------------------------------------------------------
    // P2 #37: typeblock/deployment_triggered action fires on success
    // ------------------------------------------------------------------

    public function testTriggerFiresDeploymentTriggeredAction(): void
    {
        $manager = $this->manager([$this->makeProvider('vercel')]);

        $fired        = false;
        $firedProvider = null;

        add_action('typeblock/deployment_triggered', static function (string $provider) use (&$fired, &$firedProvider): void {
            $fired         = true;
            $firedProvider = $provider;
        }, 10, 1);

        $manager->trigger('vercel', ['force' => true]);

        self::assertTrue($fired, 'typeblock/deployment_triggered action was not fired.');
        self::assertSame('vercel', $firedProvider);

        remove_all_actions('typeblock/deployment_triggered');
    }

    public function testTriggerDoesNotFireActionWhenProviderFails(): void
    {
        $manager = $this->manager([$this->makeProvider('vercel', triggerSuccess: false)]);

        $fired = false;
        add_action('typeblock/deployment_triggered', static function () use (&$fired): void { $fired = true; });

        $manager->trigger('vercel', ['force' => true]);

        self::assertFalse($fired);

        remove_all_actions('typeblock/deployment_triggered');
    }
}
