<?php

declare(strict_types=1);

namespace Veloom\Tests\Unit\Editorial;

use PHPUnit\Framework\Attributes\Test;
use Veloom\Editorial\AnnotationEngine;
use Veloom\Stubs\WordPressState;
use Veloom\Tests\Unit\veloomTestCase;

final class AnnotationEngineTest extends veloomTestCase
{
    private function engine(): AnnotationEngine
    {
        return new AnnotationEngine();
    }

    #[Test]
    public function createStoresAnAnnotationAndFiresNotifyAction(): void
    {
        $engine = $this->engine();

        $annotation = $engine->create(1, 42, 'Ada', [
            'field' => 'content',
            'start' => 10,
            'end'   => 25,
            'quote' => 'headless CMS',
            'body'  => 'Reword thisphrase',
        ]);

        self::assertSame('content', $annotation['field']);
        self::assertSame(10, $annotation['range']['start']);
        self::assertSame(25, $annotation['range']['end']);
        self::assertSame(AnnotationEngine::STATE_OPEN, $annotation['state']);
        self::assertContains('veloom/annotation_notify', WordPressState::$actions);

        self::assertCount(1, $engine->forPost(1));
    }

    #[Test]
    public function forPostFiltersByState(): void
    {
        $engine = $this->engine();
        $a = $engine->create(1, 42, 'Ada', ['field' => 'title', 'body' => 'x']);
        $engine->create(1, 42, 'Ada', ['field' => 'title', 'body' => 'y']);
        $engine->setState(1, $a['id'], AnnotationEngine::STATE_RESOLVED);

        self::assertCount(2, $engine->forPost(1, 'all'));
        self::assertCount(1, $engine->forPost(1, 'open'));
        self::assertCount(1, $engine->forPost(1, 'resolved'));
    }

    #[Test]
    public function setStateTransitionsAnnotation(): void
    {
        $engine = $this->engine();
        $a = $engine->create(1, 42, 'Ada', ['field' => 'content', 'body' => 'note']);

        $updated = $engine->setState(1, $a['id'], AnnotationEngine::STATE_RESOLVED);

        self::assertNotNull($updated);
        self::assertSame(AnnotationEngine::STATE_RESOLVED, $updated['state']);
        self::assertArrayHasKey('updatedAt', $updated);
    }

    #[Test]
    public function setStateRejectsUnknownStateAndMissingAnnotation(): void
    {
        $engine = $this->engine();
        $a = $engine->create(1, 42, 'Ada', ['field' => 'content', 'body' => 'note']);

        self::assertNull($engine->setState(1, $a['id'], 'bogus'));
        self::assertNull($engine->setState(1, 'does-not-exist', AnnotationEngine::STATE_RESOLVED));
    }

    #[Test]
    public function sidecarHidesArchivedAnnotations(): void
    {
        $engine = $this->engine();
        $open     = $engine->create(1, 42, 'Ada', ['field' => 'content', 'body' => 'keep']);
        $archived = $engine->create(1, 42, 'Ada', ['field' => 'content', 'body' => 'hide']);
        $engine->setState(1, $archived['id'], AnnotationEngine::STATE_ARCHIVED);

        $sidecar = $engine->sidecar(1);

        self::assertCount(1, $sidecar);
        self::assertSame($open['id'], $sidecar[0]['id']);
    }
}
