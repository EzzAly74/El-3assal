<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\Rfq\Model\Admin;

use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Stdlib\DateTime\DateTime;
use Spartrak\Rfq\Model\Coupon\Issuer;
use Spartrak\Rfq\Model\Notifier;
use Spartrak\Rfq\Model\Request;
use Spartrak\Rfq\Model\RequestRepository;
use Spartrak\Rfq\Model\ResourceModel\Message;
use Spartrak\Rfq\Model\Status;

/**
 * The sales team answers «اطلب سعر أفضل» — the one round (Figma D3 → D4/D5):
 *
 *   coupon       a customer-only coupon for an extra percent (Coupon\Issuer);
 *                band «وصلك خصم إضافي», the coupon card, a timeline entry
 *   price kept   band «ده أفضل سعر نقدر نقدمه», a timeline entry
 *
 * Either way the quotation is ready again, the customer may accept or
 * decline it, and is emailed («هيوصلك إيميل لما نرد»). The round is used: the
 * button does not come back.
 */
class Negotiation
{
    private const TEXT_LIMIT = 2000;

    public function __construct(
        private readonly RequestRepository $repository,
        private readonly Issuer $issuer,
        private readonly Message $messages,
        private readonly Notifier $notifier,
        private readonly DateTime $dateTime
    ) {
    }

    /**
     * @throws LocalizedException
     */
    public function answer(Request $request, string $outcome, string $message, float $percent, string $expiresOn): void
    {
        if ($request->getStatus() !== Status::NEGOTIATING) {
            throw new LocalizedException(__('This quotation is not waiting for a better price.'));
        }

        Status::assertMove($request->getStatus(), Status::READY);

        $message = mb_substr(trim(strip_tags($message)), 0, self::TEXT_LIMIT);

        if ($outcome === Request::OUTCOME_COUPON) {
            $expires = $this->date($expiresOn);
            $coupon = $this->issuer->issue($request, $this->repository->items((int) $request->getId()), $percent, $expires);

            $request->setData('coupon_rule_id', $coupon['rule_id']);
            $request->setData('coupon_code', $coupon['code']);
            $request->setData('coupon_percent', $percent);
            $request->setData('coupon_expires_at', $expires);
            $request->setData('coupon_applied', 0);

            if ($message === '') {
                $message = (string) __('We sent you a %1% discount coupon.', $this->percentLabel($percent));
            }
        } elseif ($outcome === Request::OUTCOME_PRICE_KEPT) {
            if ($message === '') {
                $message = (string) __('This is the lowest price available for these quantities.');
            }
        } else {
            throw new LocalizedException(__('Choose a coupon or keep the price.'));
        }

        $request->setData('negotiation_outcome', $outcome);
        $request->setData('negotiation_answered_at', $this->dateTime->gmtDate());
        $request->setData('status', Status::READY);
        $this->repository->save($request);

        $this->messages->add((int) $request->getId(), 'sales', $outcome, $message);
        $this->notifier->answered($request, $message);
    }

    /**
     * @throws LocalizedException
     */
    private function date(string $value): string
    {
        $value = trim($value);
        $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $value);

        if ($date === false || $date->format('Y-m-d') !== $value) {
            throw new LocalizedException(__('Choose the date the coupon is valid until.'));
        }

        if ($date < new \DateTimeImmutable('today')) {
            throw new LocalizedException(__('The coupon cannot expire in the past.'));
        }

        return $value;
    }

    private function percentLabel(float $percent): string
    {
        return rtrim(rtrim(sprintf('%.2F', $percent), '0'), '.');
    }
}
