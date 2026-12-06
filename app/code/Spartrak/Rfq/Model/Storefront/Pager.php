<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\Rfq\Model\Storefront;

/**
 * The quotation pages' pagination (Figma B1, B3): numbered 36px squares,
 * previous/next, and the caption «عرض 1–4 من 16 طلب». Plain links (`?p=`),
 * no script.
 */
class Pager
{
    /**
     * @return array{page: int, pages: int, from: int, to: int, total: int}
     */
    public static function state(int $page, int $pageSize, int $total): array
    {
        $pages = max(1, (int) ceil($total / max(1, $pageSize)));
        $page = min(max(1, $page), $pages);
        $from = $total === 0 ? 0 : ($page - 1) * $pageSize + 1;

        return [
            'page' => $page,
            'pages' => $pages,
            'from' => $from,
            'to' => min($total, $page * $pageSize),
            'total' => $total,
        ];
    }

    /**
     * The page numbers to draw: every page up to 7, otherwise the first, the
     * last and the current one with its neighbours, gaps as 0.
     *
     * @return int[]
     */
    public static function numbers(int $page, int $pages): array
    {
        if ($pages <= 7) {
            return range(1, $pages);
        }

        $keep = array_unique([1, $pages, $page - 1, $page, $page + 1]);
        $keep = array_filter($keep, static fn (int $n): bool => $n >= 1 && $n <= $pages);
        sort($keep);

        $numbers = [];
        $previous = 0;

        foreach ($keep as $number) {
            if ($number - $previous > 1) {
                $numbers[] = 0;
            }

            $numbers[] = $number;
            $previous = $number;
        }

        return $numbers;
    }
}
