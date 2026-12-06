<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\Rfq\Model;

use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Stdlib\DateTime\DateTime;
use Magento\Quote\Api\CartRepositoryInterface;
use Magento\Quote\Model\Quote;
use Spartrak\Rfq\Model\Cart\QuoteToCart;
use Spartrak\Rfq\Model\File\Storage;
use Spartrak\Rfq\Model\File\UploadValidator;
use Spartrak\Rfq\Model\ResourceModel\Message;

/**
 * What the customer can do to a quotation (Figma A, B, D). Ownership and the
 * approved-account check are the controller's job (Access,
 * RequestRepository::getForCustomer()); the moves themselves are checked
 * here, against Status.
 */
class CustomerActions
{
    private const NOTE_LIMIT = 2000;

    public function __construct(
        private readonly RequestFactory $requestFactory,
        private readonly RequestRepository $repository,
        private readonly Storage $storage,
        private readonly Message $messages,
        private readonly QuoteToCart $quoteToCart,
        private readonly CartRepositoryInterface $cartRepository,
        private readonly Notifier $notifier,
        private readonly Config $config,
        private readonly DateTime $dateTime
    ) {
    }

    /**
     * A1 → A3: the Excel file (required) and a note (optional).
     *
     * @throws LocalizedException
     */
    public function submit(int $customerId, int $storeId, string $fileField, string $note): Request
    {
        $note = $this->clean($note);

        $request = $this->requestFactory->create();
        $request->setData([
            'customer_id' => $customerId,
            'store_id' => $storeId,
            'status' => Status::IN_REVIEW,
            'customer_note' => $note !== '' ? $note : null,
            'submitted_at' => $this->now(),
        ]);
        $this->repository->save($request);

        try {
            $this->storage->store(
                (int) $request->getId(),
                UploadValidator::KIND_REQUEST,
                $fileField,
                $this->config->maxFileBytes($storeId)
            );
        } catch (LocalizedException $e) {
            // No file, no request: a request without its list is nothing the
            // sales team can price. The row goes; its file rows cascade.
            $this->repository->delete($request);
            throw $e;
        }

        if ($note !== '') {
            $this->messages->add((int) $request->getId(), 'customer', 'note', $note);
        }

        $this->notifier->received($request);
        $this->notifier->sales($request, Notifier::SALES_NEW, $note);

        return $request;
    }

    /**
     * B3 «قبول عرض السعر»: the available lines go to the cart (C1). The cart
     * is saved first: a quotation is never marked accepted with its parts
     * missing from the cart.
     *
     * @return string[] the parts that stayed out of the cart, "part — reason"
     * @throws LocalizedException
     */
    public function accept(Request $request, Quote $cart): array
    {
        Status::assertMove($request->getStatus(), Status::ACCEPTED);

        $result = $this->quoteToCart->add($request, $this->repository->items((int) $request->getId()), $cart);
        $this->cartRepository->save($cart);

        $request->setData('status', Status::ACCEPTED);
        $request->setData('accepted_at', $this->now());
        $this->repository->save($request);

        $this->notifier->sales($request, Notifier::SALES_ACCEPTED);

        return $result['skipped'];
    }

    /**
     * B6 «ارفض العرض», with an optional reason (B7 shows it).
     *
     * @throws LocalizedException
     */
    public function decline(Request $request, string $reason): void
    {
        Status::assertMove($request->getStatus(), Status::DECLINED);

        $reason = $this->clean($reason);
        $request->setData('status', Status::DECLINED);
        $request->setData('declined_at', $this->now());
        $request->setData('decline_reason', $reason !== '' ? $reason : null);
        $this->repository->save($request);

        $this->notifier->sales($request, Notifier::SALES_DECLINED, $reason);
    }

    /**
     * D2 «اطلب سعر أفضل»: once per quotation, only while it is ready and was
     * never negotiated.
     *
     * @throws LocalizedException
     */
    public function requestBetterPrice(Request $request, string $note): void
    {
        if ($request->isNegotiationUsed()) {
            throw new LocalizedException(__('A better price can be requested only once.'));
        }

        Status::assertMove($request->getStatus(), Status::NEGOTIATING);

        $note = $this->clean($note);
        $request->setData('status', Status::NEGOTIATING);
        $request->setData('negotiation_used', 1);
        $request->setData('negotiation_requested_at', $this->now());
        $this->repository->save($request);

        $this->messages->add(
            (int) $request->getId(),
            'customer',
            'negotiation',
            $note !== '' ? $note : (string) __('Requested a better price.')
        );

        $this->notifier->sales($request, Notifier::SALES_NEGOTIATION, $note);
    }

    /**
     * D4 → D4·a: «تطبيق» / «إزالة» on the quotation page. Only a preview of
     * the saving; the choice is carried into the cart on accept.
     *
     * @throws LocalizedException
     */
    public function setCouponApplied(Request $request, bool $applied): void
    {
        if ($request->getStatus() !== Status::READY || $request->getCouponCode() === null) {
            throw new LocalizedException(__('This quotation has no coupon to apply.'));
        }

        $request->setData('coupon_applied', $applied ? 1 : 0);
        $this->repository->save($request);
    }

    private function clean(string $text): string
    {
        $text = trim(strip_tags($text));

        return mb_substr($text, 0, self::NOTE_LIMIT);
    }

    private function now(): string
    {
        return $this->dateTime->gmtDate();
    }
}
