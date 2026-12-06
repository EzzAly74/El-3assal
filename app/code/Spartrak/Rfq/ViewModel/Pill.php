<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\Rfq\ViewModel;

use Magento\Framework\Phrase;
use Spartrak\Rfq\Model\Status;

/**
 * The four status pills the customer sees (Figma §7): a better-price request
 * wears «قيد المراجعة» like a request in review (D3).
 */
class Pill
{
    private function __construct()
    {
    }

    /**
     * @return array{label: Phrase, modifier: string}
     */
    public static function for(string $status): array
    {
        return match ($status) {
            Status::READY => ['label' => __('Ready'), 'modifier' => 'ready'],
            Status::ACCEPTED => ['label' => __('Accepted'), 'modifier' => 'accepted'],
            Status::DECLINED => ['label' => __('Declined'), 'modifier' => 'declined'],
            default => ['label' => __('In review'), 'modifier' => 'review'],
        };
    }
}
