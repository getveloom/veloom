<?php

declare(strict_types=1);

namespace TypeBlock\Tests\Unit\Editorial;

use TypeBlock\Editorial\ContentApprovalWorkflow;
use TypeBlock\Tests\Unit\TypeBlockTestCase;

/**
 * @covers \TypeBlock\Editorial\ContentApprovalWorkflow
 */
final class ContentApprovalWorkflowTest extends TypeBlockTestCase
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
        add_filter('typeblock/approval_chain', fn () => self::CHAIN);
    }

    private function makePost(int $id = 1, string $type = 'post', string $status = 'draft'): void
    {
        // WordPress stub — insert a fake post into the in-memory state.
        update_option("post_{$id}", ['ID' => $id, 'post_type' => $type, 'post_status' => $status]);

        // Stub get_post() for this ID.
        add_filter("get_post_{$id}", function () use ($id, $type, $status) {
            $p = new \WP_Post((object) ['ID' => $id, 'post_type' => $type, 'post_status' => $status]);
            return $p;
        });
    }

    // ------------------------------------------------------------------
    // getState — initial state
    // ------------------------------------------------------------------

    public function testGetStateReturnsInitialStateForNewPost(): void
    {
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
        $this->registerChainFilter();
        $workflow = $this->workflow();

        $state = $workflow->approve(1, approverId: 5);

        self::assertSame(1, $state['current_step']);
        self::assertFalse($state['completed']);
        self::assertSame('approved', $state['steps'][0]['status']);
        self::assertSame(5, $state['steps'][0]['approved_by']);
    }

    public function testApproveCompletesOnFinalStep(): void
    {
        $this->registerChainFilter();
        $workflow = $this->workflow();

        $workflow->approve(1, approverId: 5);  // Step 0
        $state = $workflow->approve(1, approverId: 7);  // Step 1 — final

        self::assertTrue($state['completed']);
        self::assertSame('publish', $state['final_status']);
        self::assertSame(2, $state['current_step']);
    }

    public function testApproveIsIdempotentWhenAlreadyCompleted(): void
    {
        $this->registerChainFilter();
        $workflow = $this->workflow();

        $workflow->approve(1);
        $workflow->approve(1);
        $state = $workflow->approve(1);  // Third call — already completed.

        self::assertTrue($state['completed']);
    }

    // ------------------------------------------------------------------
    // reject — reset
    // ------------------------------------------------------------------

    public function testRejectResetsToStepZero(): void
    {
        $this->registerChainFilter();
        $workflow = $this->workflow();

        $workflow->approve(1, approverId: 5);  // Advance to step 1.
        $state = $workflow->reject(1, reason: 'Needs work.', rejectorId: 3);

        self::assertFalse($state['completed']);
        self::assertTrue($state['rejected']);
        self::assertSame(0, $state['current_step']);
        self::assertSame('Needs work.', $state['reject_reason']);
        self::assertSame(3, $state['rejected_by']);
        self::assertSame(1, $state['rejected_step']);
        self::assertSame('pending', $state['steps'][0]['status']);
    }

    public function testApproveAfterRejectStartsFreshFromStepZero(): void
    {
        $this->registerChainFilter();
        $workflow = $this->workflow();

        $workflow->approve(1);
        $workflow->reject(1);
        $state = $workflow->approve(1);

        self::assertSame(1, $state['current_step']);
        self::assertFalse($state['completed']);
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
        // No approval_chain filter registered — defaults to one-step chain.
        $workflow = $this->workflow();
        $state    = $workflow->approve(1);

        self::assertTrue($state['completed']);
        self::assertSame('publish', $state['final_status']);
    }
}
