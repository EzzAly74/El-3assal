<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\B2bStorefront\Model;

use Magento\Framework\UrlInterface;
use Spartrak\B2b\Model\Document;

/**
 * One uploaded document as the Step 4 file chip shows it (Figma "Uploaded"
 * state, 1580:35078): file name, then "1.2 ميجا · معاينة".
 *
 * Used for BOTH the server-rendered chip (a resumed draft) and the JSON the
 * upload endpoint returns, so a chip can never look different depending on
 * how it got onto the page.
 */
class DocumentPresenter
{
    public function __construct(
        private readonly UrlInterface $urlBuilder
    ) {
    }

    /**
     * @return array{id: int, type_code: string, name: string, size: string, view_url: string}
     */
    public function present(Document $document): array
    {
        return [
            'id' => (int) $document->getDocumentId(),
            'type_code' => $document->getTypeCode(),
            'name' => $document->getOriginalName(),
            'size' => $this->size($document->getFileSize()),
            'view_url' => $this->urlBuilder->getUrl(
                'business/document/view',
                ['id' => (int) $document->getDocumentId(), '_secure' => true]
            ),
        ];
    }

    /**
     * Megabytes with one decimal, in English digits (user, 2026-12-02):
     * "1.2 MB" / "1.2 ميجا". Below 0.1 MB still reads 0.1, never 0.0.
     */
    public function size(int $bytes): string
    {
        $megabytes = max(0.1, round($bytes / 1048576, 1));

        return (string) __('%1 MB', number_format($megabytes, 1, '.', ''));
    }
}
