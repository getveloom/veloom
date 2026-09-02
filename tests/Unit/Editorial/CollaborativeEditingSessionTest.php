<?php

declare(strict_types=1);

namespace Veloom\Tests\Unit\Editorial;

use PHPUnit\Framework\Attributes\Test;
use Veloom\Editorial\CollaborativeEditingSession;
use Veloom\Stubs\WordPressState;
use Veloom\Tests\Unit\veloomTestCase;

final class CollaborativeEditingSessionTest extends veloomTestCase
{
    private function session(): CollaborativeEditingSession
    {
        return new CollaborativeEditingSession(null);
    }

    #[Test]
    public function heartbeatRegistersAParticipant(): void
    {
        $session = $this->session();

        $participants = $session->heartbeat(1, 42, 'Ada', ['blockId' => 'abc', 'offset' => 3]);

        self::assertCount(1, $participants);
        self::assertSame(42, $participants[0]['userId']);
        self::assertSame('Ada', $participants[0]['displayName']);
        self::assertSame('abc', $participants[0]['cursor']['blockId']);
    }

    #[Test]
    public function multipleParticipantsAreTracked(): void
    {
        $session = $this->session();
        $session->heartbeat(1, 42, 'Ada');
        $session->heartbeat(1, 43, 'Linus');

        self::assertCount(2, $session->activeParticipants(1));
    }

    #[Test]
    public function staleParticipantsArePruned(): void
    {
        $session = $this->session();
        $session->heartbeat(1, 42, 'Ada');

        // Force the stored participant's lastSeen beyond the TTL.
        $presence = WordPressState::$postMeta[1][CollaborativeEditingSession::PRESENCE_META_KEY];
        $presence['42']['lastSeen'] = time() - (CollaborativeEditingSession::PRESENCE_TTL + 10);
        WordPressState::$postMeta[1][CollaborativeEditingSession::PRESENCE_META_KEY] = $presence;

        self::assertCount(0, $session->activeParticipants(1));
    }

    #[Test]
    public function leaveRemovesParticipant(): void
    {
        $session = $this->session();
        $session->heartbeat(1, 42, 'Ada');
        $session->heartbeat(1, 43, 'Linus');

        $remaining = $session->leave(1, 42);

        self::assertCount(1, $remaining);
        self::assertSame(43, $remaining[0]['userId']);
    }

    #[Test]
    public function applyEditBumpsVersionAndRecordsHistory(): void
    {
        $session = $this->session();

        $result = $session->applyEdit(1, 42, 'Ada', [
            'target'      => 'block',
            'path'        => 'block-1',
            'value'       => 'Hello',
            'baseVersion' => 0,
        ]);

        self::assertTrue($result['accepted']);
        self::assertSame(1, $result['version']);
        self::assertSame(1, $session->version(1));

        $history = $session->history(1);
        self::assertSame(1, $history['total']);
        self::assertSame('block-1', $history['items'][0]['path']);
    }

    #[Test]
    public function staleEditIsRejectedAsConflict(): void
    {
        $session = $this->session();
        $session->applyEdit(1, 42, 'Ada', ['target' => 'title', 'path' => 'title', 'value' => 'A', 'baseVersion' => 0]);

        // Second editor still based on version 0 → conflict.
        $result = $session->applyEdit(1, 43, 'Linus', ['target' => 'title', 'path' => 'title', 'value' => 'B', 'baseVersion' => 0]);

        self::assertFalse($result['accepted']);
        self::assertTrue($result['conflict']);
        self::assertSame(1, $result['version']);
    }

    #[Test]
    public function invalidOpIsRejected(): void
    {
        $session = $this->session();

        $result = $session->applyEdit(1, 42, 'Ada', ['target' => 'bogus', 'path' => '', 'baseVersion' => 0]);

        self::assertFalse($result['accepted']);
        self::assertSame('invalid_op', $result['error']);
        self::assertSame(0, $session->version(1));
    }

    #[Test]
    public function termSelectionMergesWithRemoveWinning(): void
    {
        $session = $this->session();

        $merged = $session->mergeTermSelection(
            add: [3, 4],
            remove: [2],
            current: [1, 2],
        );

        self::assertSame([1, 3, 4], $merged);
    }

    #[Test]
    public function termSelectionRemoveWinsOverConcurrentAdd(): void
    {
        $session = $this->session();

        $merged = $session->mergeTermSelection(add: [5], remove: [5], current: [1]);

        self::assertSame([1], $merged);
    }

    #[Test]
    public function historyIsPaginatedNewestFirst(): void
    {
        $session = $this->session();
        for ($i = 0; $i < 5; $i++) {
            $session->applyEdit(1, 42, 'Ada', ['target' => 'block', 'path' => "b{$i}", 'value' => $i, 'baseVersion' => $i]);
        }

        $page = $session->history(1, 1, 2);

        self::assertSame(5, $page['total']);
        self::assertCount(2, $page['items']);
        // Newest first → last applied op (b4) leads.
        self::assertSame('b4', $page['items'][0]['path']);
    }
}
