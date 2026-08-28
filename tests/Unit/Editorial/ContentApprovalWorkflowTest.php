<?php

declare(strict_types=1);

namespace Veloom\Tests\Unit\Editorial;

use PHPUnit\Framework\Attributes\CoversClass;
use Veloom\Editorial\ContentApprovalWorkflow;
use Veloom\Tests\Unit\veloomTestCase;

#[CoversClass(ContentApprovalWorkflow::class)]
final class ContentApprovalWorkflowTest extends veloomTestCase
{
    /** Two-step approval chain for post type 'post'. */
    private const CHAIN = [
        'post' => [
            'steps' => [
                ['role' => 'editor',        'label' => 'Editor Review'],
                ['role' => 'administrator', 'label' => 'Final Approval'],
            ],
            'final_status' => 'publish',
        ],
    ];

    private function workflow(): ContentApprovalWorkflow
    {
        $settings = $this->settings([]);
        return new ContentApprovalWorkflow($settings, null, null, null);
    }

    private function registerChainFilter(): void
    {
        add_filter('veloom/approval_chain', fn () => self::CHAIN);
    }

    /**
     * Register a fake WP_Post in the in-memory WP stub environment.
     *
     * The test environment's get_post() reads from wp_cache / the in-memory
     * post store. We use wp_cache_set to inject a WP_Post object directly,
     * which is what the real WordPress get_post() checks first.
     *
     * Note: approverId = 0 in tests bypasses the role check
     * (guard: `if ($approverId > 0 && !$this->userHasStepCapability(...))`),
     * so tests that don't need role enforcement can safely pass 0.
     */
    private function makePost(int $id = 1, string $type = 'post', string $status = 'draft'): \WP_Post
    {
        $post = new \WP_Post((object) [
            'ID'           => $id,
            'post_type'    => $type,
            'post_status'  => $status,
            'post_title'   => "Test Post {$id}",
            'post_name'    => "test-post-{$id}",
            'post_content' => '',
            'post_excerpt' => '',
            'post_author'  => 1,
        ]);

        // Inject into the WP object cache so get_post() returns it.
        wp_cache_set($id, $post, 'posts');
        // Also inject into the post data store used by some WP versions.
        wp_cache_set($id, $post, 'post_objects');

        return $post;
    }

    // ------------------------------------------------------------------
    // getState — initial state
    // ------------------------------------------------------------------

    public function testGetStateReturnsInitialStateForNewPost(): void
    {
        $this->makePost(1);
        $this->registerChainFilter();
        $workflow = $this->workflow();

        $state = $workflow->getState(1);

        self::assertFalse($state['completed']);
        self::assertFalse($state['rejected']);
        self::assertSame(0, $state['current_step']);
        self::assertCount(2, $state['steps']);
        self::assertSame('pending', $state['steps'][0]['status']);
        self::assertSame('pending', $state['steps'][1]['status']);
    }

    // ------------------------------------------------------------------
    // approve — step progression
    // ------------------------------------------------------------------

    public function testApproveAdvancesToNextStep(): void
    {
        $this->makePost(1);
        $this->registerChainFilter();
        $workflow = $this->workflow();

        // approverId=0 bypasses role check — testing state transitions only.
        $state = $workflow->approve(1, approverId: 0);

        self::assertSame(1, $state['current_step']);
        self::assertFalse($state['completed']);
        self::assertSame('approved', $state['steps'][0]['status']);
        self::assertSame(0, $state['steps'][0]['approved_by']);
    }

    public function testApproveCompletesOnFinalStep(): void
    {
        $this->makePost(1);
        $this->registerChainFilter();
        $workflow = $this->workflow();

        $workflow->approve(1, approverId: 0); // Step 0
        $state = $workflow->approve(1, approverId: 0); // Step 1 — final

        self::assertTrue($state['completed']);
        self::assertSame('publish', $state['final_status']);
        self::assertSame(2, $state['current_step']);
    }

    public function testApproveIsIdempotentWhenAlreadyCompleted(): void
    {
        $this->makePost(1);
        $this->registerChainFilter();
        $workflow = $this->workflow();

        $workflow->approve(1);
        $workflow->approve(1);
        $state = $workflow->approve(1); // Third call — already completed.

        self::assertTrue($state['completed']);
    }

    // ------------------------------------------------------------------
    // reject — reset
    // ------------------------------------------------------------------

    public function testRejectResetsToStepZero(): void
    {
        $this->makePost(1);
        $this->registerChainFilter();
        $workflow = $this->workflow();

        $workflow->approve(1, approverId: 0); // Advance to step 1.
        $state = $workflow->reject(1, reason: 'Needs work.', rejectorId: 0);

        self::assertFalse($state['completed']);
        self::assertTrue($state['rejected']);
        self::assertSame(0, $state['current_step']);
        self::assertSame('Needs work.', $state['reject_reason']);
        self::assertSame(0, $state['rejected_by']);
        self::assertSame(1, $state['rejected_step']);
        self::assertSame('pending', $state['steps'][0]['status']);
    }

    public function testApproveAfterRejectClearsRejectionMetadata(): void
    {
        $this->makePost(1);
        $this->registerChainFilter();
        $workflow = $this->workflow();

        $workflow->approve(1);
        $workflow->reject(1, reason: 'Not ready.');
        $state = $workflow->approve(1); // Re-submit after rejection.

        // Rejection metadata must be cleared when approving from step 0.
        self::assertFalse($state['rejected']);
        self::assertNull($state['rejected_at']);
        self::assertNull($state['rejected_by']);
        self::assertNull($state['reject_reason']);
        self::assertNull($state['rejected_step']);
        self::assertSame(1, $state['current_step']);
        self::assertFalse($state['completed']);
    }

    // ------------------------------------------------------------------
    // Role enforcement
    // ------------------------------------------------------------------

    public function testApproveReturnsErrorWhenApproverLacksRole(): void
    {
        $this->makePost(1);
        $this->registerChainFilter();
        $workflow = $this->workflow();

        // approverId=999 — a non-existent user will fail user_can() check.
        $state = $workflow->approve(1, approverId: 999);

        self::assertArrayHasKey('error', $state);
        self::assertStringContainsString('editor', $state['error']);
    }

    public function testRejectReturnsErrorWhenRejectorLacksRole(): void
    {
        $this->makePost(1);
        $this->registerChainFilter();
        $workflow = $this->workflow();

        $state = $workflow->reject(1, reason: 'Bad', rejectorId: 999);

        self::assertArrayHasKey('error', $state);
    }

    // ------------------------------------------------------------------
    // Error path
    // ------------------------------------------------------------------

    public function testGetStateReturnsErrorForNonExistentPost(): void
    {
        $workflow = $this->workflow();
        $state    = $workflow->getState(99999);

        self::assertArrayHasKey('error', $state);
    }

    // ------------------------------------------------------------------
    // Default single-step chain (no filter configured)
    // ------------------------------------------------------------------

    public function testDefaultSingleStepChainPublishesOnFirstApproval(): void
    {
        $this->makePost(1);
        // No approval_chain filter registered — defaults to one-step chain.
        $workflow = $this->workflow();
        $state    = $workflow->approve(1);

        self::assertTrue($state['completed']);
        self::assertSame('publish', $state['final_status']);
    }
}
