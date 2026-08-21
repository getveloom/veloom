<?php

declare(strict_types=1);

namespace TypeBlock\Editorial;

use TypeBlock\Auth\AuditLog;
use TypeBlock\Realtime\RealtimeManager;
use TypeBlock\Settings\SettingsRepository;
use TypeBlock\Webhooks\WebhookDispatcher;
use WP_Post;

/**
 * Content Approval Workflow — Phase 21.
 *
 * Provides a configurable multi-step approval chain for editorial content.
 *
 * Usage:
 *  1. Define the approval chain per post type via the typeblock/approval_chain filter.
 *  2. Call approve($postId) / reject($postId, $reason) from EditorialStateController.
 *  3. On full approval, the post is automatically transitioned to "pending" or "publish"
 *     depending on the chain configuration.
 *
 * State is stored in post meta (_typeblock_approval_state) so it survives
 * server restarts and works on standard shared hosting.
 */
final class ContentApprovalWorkflow
{
    private const APPROVAL_META_KEY = '_typeblock_approval_state';

    public function __construct(
        private readonly SettingsRepository $settings,
        private readonly ?AuditLog $auditLog,
        private readonly ?RealtimeManager $realtimeManager,
        private readonly ?WebhookDispatcher $webhookDispatcher,
    ) {}

    // ------------------------------------------------------------------
    // Public API
    // ------------------------------------------------------------------

    /**
     * Approve a post at the current approval step.
     *
     * Returns the updated approval state. When the final step is reached,
     * transitions the post to the configured final_status (default: publish).
     *
     * @return array<string, mixed>  Updated approval state.
     */
    public function approve(int $postId, int $approverId = 0): array
    {
        $post = get_post($postId);
        if (! $post instanceof WP_Post) {
            return $this->errorState('Post not found.');
        }

        $chain = $this->getChain($post->post_type);
        $state = $this->loadState($postId, $chain);

        if ($state['completed']) {
            return $state;
        }

        $currentStep = $state['current_step'];

        if (! isset($chain['steps'][$currentStep])) {
            return $this->errorState('Invalid approval step.');
        }

        // Record the approval for this step.
        $state['steps'][$currentStep]['approved_by']  = $approverId;
        $state['steps'][$currentStep]['approved_at']  = gmdate('c');
        $state['steps'][$currentStep]['status']       = 'approved';

        $nextStep = $currentStep + 1;

        if ($nextStep >= count($chain['steps'])) {
            // All steps approved — finalize.
            $state['completed']    = true;
            $state['final_status'] = $chain['final_status'] ?? 'publish';
            $state['current_step'] = $nextStep;

            $finalStatus = $state['final_status'];
            wp_update_post(['ID' => $postId, 'post_status' => $finalStatus]);

            $this->auditLog?->log('approval_completed', [
                'post_id'      => $postId,
                'final_status' => $finalStatus,
                'approver_id'  => $approverId,
            ]);

            $this->realtimeManager?->dispatch('editorial.approved', [
                'postId'      => $postId,
                'finalStatus' => $finalStatus,
            ], $postId);

            $this->webhookDispatcher?->dispatch('content_approved', [
                'post_id'      => $postId,
                'final_status' => $finalStatus,
            ]);

            /**
             * Fires when all approval steps are completed.
             *
             * @param int    $postId      Post ID.
             * @param string $finalStatus The status set after full approval.
             */
            do_action('typeblock/approval_completed', $postId, $finalStatus);
        } else {
            // Advance to next step.
            $state['current_step'] = $nextStep;

            $this->auditLog?->log('approval_step_approved', [
                'post_id'     => $postId,
                'step'        => $currentStep,
                'approver_id' => $approverId,
            ]);

            $this->realtimeManager?->dispatch('editorial.approval_step', [
                'postId'       => $postId,
                'step'         => $currentStep,
                'nextStep'     => $nextStep,
                'totalSteps'   => count($chain['steps']),
            ], $postId);
        }

        $this->saveState($postId, $state);

        return $state;
    }

    /**
     * Reject a post at the current approval step.
     *
     * Resets approval state to step 0 and sets post status to 'draft'.
     *
     * @return array<string, mixed>  Updated approval state.
     */
    public function reject(int $postId, string $reason = '', int $rejectorId = 0): array
    {
        $post = get_post($postId);
        if (! $post instanceof WP_Post) {
            return $this->errorState('Post not found.');
        }

        $chain = $this->getChain($post->post_type);
        $state = $this->loadState($postId, $chain);

        $rejectedAtStep = $state['current_step'];

        // Reset all step states.
        foreach ($state['steps'] as &$step) {
            $step['status']      = 'pending';
            $step['approved_by'] = null;
            $step['approved_at'] = null;
        }
        unset($step);

        $state['current_step']  = 0;
        $state['completed']     = false;
        $state['rejected']      = true;
        $state['rejected_at']   = gmdate('c');
        $state['rejected_by']   = $rejectorId;
        $state['rejected_step'] = $rejectedAtStep;
        $state['reject_reason'] = $reason;

        $this->saveState($postId, $state);

        wp_update_post(['ID' => $postId, 'post_status' => 'draft']);

        $this->auditLog?->log('approval_rejected', [
            'post_id'     => $postId,
            'step'        => $rejectedAtStep,
            'reason'      => $reason,
            'rejector_id' => $rejectorId,
        ]);

        $this->realtimeManager?->dispatch('editorial.rejected', [
            'postId'  => $postId,
            'step'    => $rejectedAtStep,
            'reason'  => $reason,
        ], $postId);

        $this->webhookDispatcher?->dispatch('content_rejected', [
            'post_id' => $postId,
            'reason'  => $reason,
        ]);

        /**
         * Fires when a post is rejected in the approval workflow.
         *
         * @param int    $postId  Post ID.
         * @param string $reason  Rejection reason.
         */
        do_action('typeblock/approval_rejected', $postId, $reason);

        return $state;
    }

    /**
     * Returns the current approval state for a post.
     *
     * @return array<string, mixed>
     */
    public function getState(int $postId): array
    {
        $post = get_post($postId);
        if (! $post instanceof WP_Post) {
            return $this->errorState('Post not found.');
        }

        $chain = $this->getChain($post->post_type);
        return $this->loadState($postId, $chain);
    }

    // ------------------------------------------------------------------
    // Helpers
    // ------------------------------------------------------------------

    /**
     * Get the approval chain for a post type.
     *
     * Developers define chains via the typeblock/approval_chain filter:
     *
     *   add_filter('typeblock/approval_chain', function (array $chains): array {
     *       $chains['post'] = [
     *           'steps'        => [['role' => 'editor', 'label' => 'Editor Review'], ['role' => 'administrator', 'label' => 'Final Approval']],
     *           'final_status' => 'publish',
     *       ];
     *       return $chains;
     *   });
     *
     * @return array{steps: array<int, array{role: string, label: string}>, final_status: string}
     */
    private function getChain(string $postType): array
    {
        /**
         * Filter the approval chain configuration.
         *
         * @param array<string, array{steps: array<int, array{role: string, label: string}>, final_status: string}> $chains
         */
        $chains = (array) apply_filters('typeblock/approval_chain', []);

        $chain = $chains[$postType] ?? $chains['default'] ?? null;

        if (! is_array($chain) || empty($chain['steps'])) {
            // Default single-step chain (any authenticated user can approve).
            return [
                'steps'        => [['role' => 'editor', 'label' => 'Review']],
                'final_status' => 'publish',
            ];
        }

        return $chain;
    }

    /**
     * Load the stored approval state, initialising it from the chain if absent.
     *
     * @param  array<string, mixed> $chain
     * @return array<string, mixed>
     */
    private function loadState(int $postId, array $chain): array
    {
        $stored = get_post_meta($postId, self::APPROVAL_META_KEY, true);

        if (is_array($stored) && isset($stored['steps'])) {
            return $stored;
        }

        // Build initial state from chain definition.
        $steps = [];
        foreach ($chain['steps'] as $i => $stepDef) {
            $steps[$i] = [
                'index'       => $i,
                'role'        => $stepDef['role'] ?? 'editor',
                'label'       => $stepDef['label'] ?? "Step {$i}",
                'status'      => 'pending',
                'approved_by' => null,
                'approved_at' => null,
            ];
        }

        return [
            'post_id'      => $postId,
            'current_step' => 0,
            'completed'    => false,
            'rejected'     => false,
            'final_status' => $chain['final_status'] ?? 'publish',
            'steps'        => $steps,
        ];
    }

    /** @param array<string, mixed> $state */
    private function saveState(int $postId, array $state): void
    {
        update_post_meta($postId, self::APPROVAL_META_KEY, $state);
    }

    /** @return array<string, mixed> */
    private function errorState(string $message): array
    {
        return ['error' => $message];
    }
}
