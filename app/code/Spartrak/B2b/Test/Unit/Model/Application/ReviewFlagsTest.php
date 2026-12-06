<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\B2b\Test\Unit\Model\Application;

use Magento\Framework\Stdlib\DateTime\DateTime;
use PHPUnit\Framework\TestCase;
use Spartrak\B2b\Model\Application\History;
use Spartrak\B2b\Model\Application\ReviewFlags;
use Spartrak\B2b\Model\Document;
use Spartrak\B2b\Model\ResourceModel\ApplicationEvent;
use Spartrak\B2b\Model\ResourceModel\ReviewFlag;

class ReviewFlagsTest extends TestCase
{
    public function testEmptyNotesAreDroppedAndTheRestTrimmedAndBounded(): void
    {
        $stored = null;
        $resource = $this->createMock(ReviewFlag::class);
        $resource->expects(self::once())->method('replace')->willReturnCallback(
            static function (int $customerId, array $rows) use (&$stored): void {
                $stored = $rows;
            }
        );

        $flags = new ReviewFlags($resource, $this->clock());
        $flags->replace(
            7,
            ['tax_card' => '  الرقم مش مطابق  ', 'address' => '   ', 'company_name' => ''],
            ['commercial_register' => str_repeat('ب', 600), str_repeat('x', 40) => 'too long a code']
        );

        self::assertSame([
            ['target' => 'field', 'code' => 'tax_card', 'message' => 'الرقم مش مطابق'],
            ['target' => 'document', 'code' => 'commercial_register', 'message' => str_repeat('ب', 512)],
        ], $stored);
    }

    /**
     * The admin flagged the file in the slot. A file uploaded LATER answers
     * the note; the same file (or one from the same second) still carries it.
     */
    public function testADocumentFlagAppliesOnlyToTheFileTheAdminSaw(): void
    {
        $flags = new ReviewFlags($this->createMock(ReviewFlag::class), $this->clock());
        $flag = ['message' => 'الصورة مقصوصة', 'created_at' => '2026-11-25 10:00:00'];

        self::assertTrue($flags->appliesTo($flag, $this->document('2026-11-24 09:00:00')));
        self::assertTrue($flags->appliesTo($flag, $this->document('2026-11-25 10:00:00')));
        self::assertFalse($flags->appliesTo($flag, $this->document('2026-11-26 08:00:00')));
        self::assertFalse($flags->appliesTo($flag, null));
    }

    public function testTheLatestSubmissionIsTheResubmissionWhenThereIsOne(): void
    {
        $history = new History($this->createMock(ApplicationEvent::class), $this->clock());
        $events = [
            ['event' => History::SUBMITTED, 'created_at' => '2026-11-24 10:00:00'],
            ['event' => History::CHANGES_REQUESTED, 'created_at' => '2026-11-25 10:00:00'],
            ['event' => History::RESUBMITTED, 'created_at' => '2026-11-26 10:00:00'],
        ];

        self::assertSame(History::RESUBMITTED, $history->latestSubmission($events)['event'] ?? null);
        self::assertSame(History::SUBMITTED, $history->latestSubmission(array_slice($events, 0, 2))['event'] ?? null);
        self::assertNull($history->latestSubmission([]));
    }

    private function document(string $createdAt): Document
    {
        $document = $this->getMockBuilder(Document::class)
            ->disableOriginalConstructor()
            ->onlyMethods([])
            ->getMock();
        $document->setData('created_at', $createdAt);

        return $document;
    }

    private function clock(): DateTime
    {
        $clock = $this->createMock(DateTime::class);
        $clock->method('gmtDate')->willReturn('2026-12-02 12:00:00');

        return $clock;
    }
}
