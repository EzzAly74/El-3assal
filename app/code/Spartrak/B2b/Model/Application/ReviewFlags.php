<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\B2b\Model\Application;

use Magento\Framework\Stdlib\DateTime\DateTime;
use Spartrak\B2b\Model\Document;
use Spartrak\B2b\Model\ResourceModel\ReviewFlag;

/**
 * What the admin asked an applicant to fix, attached to the field or document
 * it is about (Figma 1598:81094: the register number's red hint, the tax
 * card's red chip).
 *
 * The general reasons — the bullets in the "محتاجين منك تعدّل:" box — are not
 * here: they are the rejection reason already stored on the customer and
 * emailed, one bullet per line. These are the per-item notes on top of it.
 *
 * WHEN A FLAG STOPS APPLYING
 * ==========================
 * A document flag is about the FILE the admin looked at. Once the applicant
 * replaces that file, the note is answered, and the chip must turn back to
 * normal without anybody clearing anything: `appliesTo()` compares the file's
 * upload time with the flag's. A field flag stays until the application is
 * resubmitted, which is when Draft clears the whole set.
 */
class ReviewFlags
{
    public const TARGET_FIELD = 'field';

    public const TARGET_DOCUMENT = 'document';

    /** The column's length. */
    private const MAX_MESSAGE = 512;

    public function __construct(
        private readonly ReviewFlag $flags,
        private readonly DateTime $dateTime
    ) {
    }

    /**
     * Replace the customer's flags. Empty notes are dropped, so an admin form
     * that posts every field can be passed through as it is.
     *
     * @param array<string, string> $fieldNotes field name => note
     * @param array<string, string> $documentNotes document type code => note
     */
    public function replace(int $customerId, array $fieldNotes, array $documentNotes): void
    {
        $rows = [];

        foreach ([self::TARGET_FIELD => $fieldNotes, self::TARGET_DOCUMENT => $documentNotes] as $target => $notes) {
            foreach ($notes as $code => $message) {
                $message = trim((string) $message);
                $code = (string) $code;

                if ($message === '' || $code === '' || strlen($code) > 32) {
                    continue;
                }

                $rows[] = [
                    'target' => $target,
                    'code' => $code,
                    'message' => mb_substr($message, 0, self::MAX_MESSAGE),
                ];
            }
        }

        $this->flags->replace($customerId, $rows, $this->dateTime->gmtDate());
    }

    /**
     * @return array{fields: array<string, string>, documents: array<string, array{message: string, created_at: string}>}
     */
    public function forCustomer(int $customerId): array
    {
        $result = ['fields' => [], 'documents' => []];

        foreach ($this->flags->forCustomer($customerId) as $flag) {
            if ($flag['target'] === self::TARGET_FIELD) {
                $result['fields'][$flag['code']] = $flag['message'];
            } elseif ($flag['target'] === self::TARGET_DOCUMENT) {
                $result['documents'][$flag['code']] = [
                    'message' => $flag['message'],
                    'created_at' => $flag['created_at'],
                ];
            }
        }

        return $result;
    }

    /**
     * Whether a document flag still applies to the file now in its slot.
     * Both timestamps are UTC 'Y-m-d H:i:s' from the same database clock, so
     * they compare as strings. A file uploaded in the same second as the flag
     * counts as the flagged one: the admin cannot have seen a newer file.
     *
     * @param array{message: string, created_at: string} $flag
     */
    public function appliesTo(array $flag, ?Document $document): bool
    {
        return $document !== null && $document->getCreatedAt() <= $flag['created_at'];
    }

    public function clear(int $customerId): void
    {
        $this->flags->deleteForCustomer($customerId);
    }
}
