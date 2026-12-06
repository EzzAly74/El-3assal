<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\Rfq\Model\Config\Source;

use Magento\Framework\Data\OptionSourceInterface;
use Magento\Framework\Phrase;
use Spartrak\Rfq\Model\Status as RequestStatus;

/**
 * The admin's names for a request's status. The customer sees four pills
 * (ViewModel\QuoteView); the sales team needs every state, `negotiating`
 * and `cancelled` included.
 */
class Status implements OptionSourceInterface
{
    public static function label(string $status): Phrase
    {
        return match ($status) {
            RequestStatus::IN_REVIEW => __('In review'),
            RequestStatus::READY => __('Ready'),
            RequestStatus::NEGOTIATING => __('Better price requested'),
            RequestStatus::ACCEPTED => __('Accepted'),
            RequestStatus::DECLINED => __('Declined'),
            RequestStatus::CANCELLED => __('Cancelled (account closed)'),
            default => __($status),
        };
    }

    /**
     * @return array<int, array{value: string, label: Phrase}>
     */
    public function toOptionArray(): array
    {
        return array_map(
            static fn (string $status): array => ['value' => $status, 'label' => self::label($status)],
            RequestStatus::all()
        );
    }
}
