<?php

declare(strict_types=1);

namespace Veloom\Editorial;

use Veloom\Auth\AuditLog;
use Veloom\Realtime\RealtimeManager;
use Veloom\Settings\SettingsRepository;
use Veloom\Webhooks\WebhookDispatcher;
use WP_Post;

/**
 * Content Approval Workflow — Phase 21.
 *
 * Provides a configurable multi-step approval chain for editorial content.
 *
 * Fixes applied:
 *  - P0 #6: replaced non-existent $auditLog->log() with $auditLog->logAction()
 *  - P0 #7: enforce role-based authorization per chain step in approve()/reject()
 *  - P1 #20: clear rejection metadata when a post is re-submitted after rejection
 */
final class ContentApprovalWorkflow
{
    private const APPROVAL_META_KEY = '_veloom_approval_state';

    /** Map chain role names to WordPress capabilities. */
    private const ROLE_CAPABILITY_MAP = [
        'editor'        => 'edit_others_posts',
        'administrator' => 'manage_options',
        'author'        => 'publish_posts',
        'contributor'   => 'edit_posts',
        'subscriber'    => 'read',
    ];

    public function __construct(
        private readonly SettingsRepository $settings,
        private readonly ?AuditLog $auditLog,
        private readonly ?RealtimeManager $realtimeManager,
        private readonly ?WebhookDispatcher $webhookDispatcher,
    ) {
    }

    // ------------------------------------------------------------------
    // Public API
    // ------------------------------------------------------------------

    /**
     * Approve a post at the current approval step.
     *
     * @return array<string, mixed>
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

        // P0 #7: Enforce the required WordPress role for this step.
        $requiredRole = (string) ($chain['steps'][$currentStep]['role'] ?? 'editor');
        if ($approverId > 0 && ! $this->userHasStepCapability($approverId, $requiredRole)) {
            return $this->errorState("Approver does not have the required role '{$requiredRole}' for this step.");
        }

        // P1 #20: Clear rejection metadata when re-approving from step 0 after a rejection.
        if ($currentStep === 0 && ($state['rejected'] ?? false)) {
            $state['rejected']      = false;
            $state['rejected_at']   = null;
            $state['rejected_by']   = null;
            $state['reject_reason'] = null;
            $state['rejected_step'] = null;
        }

        $state['steps'][$currentStep]['approved_by'] = $approverId;
        $state['steps'][$currentStep]['approved_at'] = gmdate('c');
        $state['steps'][$currentStep]['status']      = 'approved';

        $nextStep = $currentStep + 1;

        if ($nextStep >= count($chain['steps'])) {
            // All steps approved — finalize.
            $state['completed']    = true;
            $state['final_status'] = $chain['final_status'] ?? 'publish';
            $state['current_step'] = $nextStep;

            $finalStatus = $state['final_status'];
            wp_update_post(['ID' => $postId, 'post_status' => $finalStatus]);

            // P0 #6: use logAction() — AuditLog::log() does not exist.
            $this->auditLog?->logAction('approval_completed', [
                'post_id'      => $postId,
                'final_status' => $finalStatus,
                'approver_id'  => $approverId,
            ]);

            $this->realtimeManager?->enqueue(
                \Veloom\Realtime\RealtimeManager::channelForPost($postId),
                new \Veloom\Realtime\RealtimeEvent('editorial.approved', [
                'postId'      => $postId,
                'finalStatus' => $finalStatus,
                ])
            );

            $this->webhookDispatcher?->dispatch('content_approved', [
                'post_id'      => $postId,
                'final_status' => $finalStatus,
            ]);

            do_action('veloom/approval_completed', $postId, $finalStatus);
        } else {
            $state['current_step'] = $nextStep;

            $this->auditLog?->logAction('approval_step_approved', [
                'post_id'     => $postId,
                'step'        => $currentStep,
                'approver_id' => $approverId,
            ]);

            $this->realtimeManager?->enqueue(
                \Veloom\Realtime\RealtimeManager::channelForPost($postId),
                new \Veloom\Realtime\RealtimeEvent('editorial.approval_step', [
                    'postId'     => $postId,
                    'step'       => $currentStep,
                    'nextStep'   => $nextStep,
                    'totalSteps' => count($chain['steps']),
                ])
            );
        }

        $this->saveState($postId, $state);

        return $state;
    }

    /**
     * Reject a post at the current approval step.
     *
     * @return array<string, mixed>
     */
    public function reject(int $postId, string $reason = '', int $rejectorId = 0): array
    {
        $post = get_post($postId);
        if (! $post instanceof WP_Post) {
            return $this->errorState('Post not found.');
        }

        $chain = $this->getChain($post->post_type);
        $state = $this->loadState($postId, $chain);

        // EW-1: guard against rejecting already-completed/published posts.
        // Rejecting a completed post has significant side effects (reverts to draft).
        // Require an explicit override via the veloom/approval_allow_reject_completed filter.
        if ($state['completed'] ?? false) {
            $allowRejection = (bool) apply_filters('veloom/approval_allow_reject_completed', false, $postId);
            if (! $allowRejection) {
                return $this->errorState('Cannot reject a completed approval workflow. Use the filter veloom/approval_allow_reject_completed to enable this.');
            }
        }

        $rejectedAtStep = $state['current_step'];

        // EW-2: validate step index bounds — after completion current_step equals
        // count(steps) which is out of bounds. Use the last valid step index.
        $lastValidStep  = max(0, count($chain['steps']) - 1);
        $rejectedAtStep = min($rejectedAtStep, $lastValidStep);

        // Enforce the required role for the current step.
        $requiredRole = (string) ($chain['steps'][$rejectedAtStep]['role'] ?? 'editor');
        if ($rejectorId > 0 && ! $this->userHasStepCapability($rejectorId, $requiredRole)) {
            return $this->errorState("Rejector does not have the required role '{$requiredRole}' for this step.");
        }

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

        $this->auditLog?->logAction('approval_rejected', [
            'post_id'     => $postId,
            'step'        => $rejectedAtStep,
            'reason'      => $reason,
            'rejector_id' => $rejectorId,
        ]);

        $this->realtimeManager?->enqueue(
            \Veloom\Realtime\RealtimeManager::channelForPost($postId),
            new \Veloom\Realtime\RealtimeEvent('editorial.rejected', [
                'postId' => $postId,
                'step'   => $rejectedAtStep,
                'reason' => $reason,
            ])
        );

        $this->webhookDispatcher?->dispatch('content_rejected', [
            'post_id' => $postId,
            'reason'  => $reason,
        ]);

        do_action('veloom/approval_rejected', $postId, $reason);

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
     * P0 #7: Check whether a user has the capability required for a chain step role.
     */
    private function userHasStepCapability(int $userId, string $role): bool
    {
        $cap = self::ROLE_CAPABILITY_MAP[$role] ?? 'manage_options';
        return user_can($userId, $cap);
    }

    /**
     * @return array{steps: array<int, array{role: string, label: string}>, final_status: string}
     */
    private function getChain(string $postType): array
    {
        $chains = (array) apply_filters('veloom/approval_chain', []);
        $chain  = $chains[$postType] ?? $chains['default'] ?? null;

        if (! is_array($chain) || empty($chain['steps'])) {
            return [
                'steps'        => [['role' => 'editor', 'label' => 'Review']],
                'final_status' => 'publish',
            ];
        }

        /** @var array{steps: array<int, array{role: string, label: string}>, final_status: string} $chain */
        return $chain;
    }

    /**
     * @param  array<string, mixed> $chain
     * @return array<string, mixed>
     */
    private function loadState(int $postId, array $chain): array
    {
        $stored = get_post_meta($postId, self::APPROVAL_META_KEY, true);

        if (is_array($stored) && isset($stored['steps'])) {
            return $stored;
        }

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
            'post_id'       => $postId,
            'current_step'  => 0,
            'completed'     => false,
            'rejected'      => false,
            'rejected_at'   => null,
            'rejected_by'   => null,
            'reject_reason' => null,
            'rejected_step' => null,
            'final_status'  => $chain['final_status'] ?? 'publish',
            'steps'         => $steps,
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
