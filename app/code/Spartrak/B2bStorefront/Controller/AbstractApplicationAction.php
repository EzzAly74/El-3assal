<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\B2bStorefront\Controller;

use Magento\Customer\Api\CustomerRepositoryInterface;
use Magento\Customer\Api\Data\CustomerInterface;
use Magento\Customer\Model\Session as CustomerSession;
use Magento\Framework\App\Action\Action;
use Magento\Framework\App\Action\Context;
use Magento\Framework\Controller\Result\Json as JsonResult;
use Magento\Framework\Controller\Result\JsonFactory;
use Magento\Framework\Exception\LocalizedException;
use Psr\Log\LoggerInterface;
use Spartrak\B2b\Exception\ApplicationValidationException;

/**
 * Shared plumbing for the wizard's signed-in JSON endpoints (Steps 1, 3, 4).
 *
 * The response envelope is Spartrak_CustomerAuth's — `success`, and on
 * failure `message` — so the wizard's script handles Step 2 (CustomerAuth's
 * endpoints) and the rest identically. One addition: `errors`, a field =>
 * message map, because Figma's Step 3 error state shows several fields
 * failing at once (Spartrak\B2b\Exception\ApplicationValidationException).
 *
 * CSRF: these are POST actions WITHOUT CsrfAwareActionInterface, so Magento
 * validates `form_key` on every one before execute() runs — the same choice,
 * for the same reason, as CustomerAuth's AbstractJsonAction.
 *
 * Errors: shopper-facing LocalizedException messages are returned; anything
 * else is logged and answered with a generic message, never its detail.
 */
abstract class AbstractApplicationAction extends Action
{
    protected const HTTP_BAD_REQUEST = 400;

    protected const HTTP_UNAUTHORIZED = 401;

    protected const HTTP_INTERNAL_ERROR = 500;

    public function __construct(
        Context $context,
        private readonly JsonFactory $jsonFactory,
        private readonly CustomerSession $customerSession,
        private readonly CustomerRepositoryInterface $customerRepository,
        protected readonly LoggerInterface $logger
    ) {
        parent::__construct($context);
    }

    /**
     * @return array<string, mixed> merged into the success envelope
     *
     * @throws LocalizedException
     */
    abstract protected function handle(CustomerInterface $customer): array;

    /**
     * @inheritDoc
     */
    public function execute()
    {
        if (!$this->getRequest()->isPost()) {
            return $this->error(__('Invalid request method.'), self::HTTP_BAD_REQUEST);
        }

        if (!$this->customerSession->isLoggedIn()) {
            return $this->error(__('Please sign in to continue.'), self::HTTP_UNAUTHORIZED);
        }

        try {
            $customer = $this->customerRepository->getById((int) $this->customerSession->getCustomerId());

            return $this->jsonFactory->create()->setData(
                array_merge(['success' => true], $this->handle($customer))
            );
        } catch (ApplicationValidationException $e) {
            // Must stay above LocalizedException, which it extends.
            return $this->error($e->getMessage(), self::HTTP_BAD_REQUEST, ['errors' => $e->getErrors()]);
        } catch (LocalizedException $e) {
            return $this->error($e->getMessage(), self::HTTP_BAD_REQUEST);
        } catch (\Throwable $e) {
            $this->logger->critical(
                'Spartrak_B2bStorefront: unhandled error in ' . static::class . ': ' . $e->getMessage(),
                ['exception' => $e]
            );

            return $this->error(__('Something went wrong. Please try again.'), self::HTTP_INTERNAL_ERROR);
        }
    }

    /**
     * Scalar POST value, trimmed. `field[]=x` becomes ''.
     */
    protected function postString(string $key): string
    {
        $value = $this->getRequest()->getParam($key);

        return is_scalar($value) ? trim((string) $value) : '';
    }

    protected function customerSession(): CustomerSession
    {
        return $this->customerSession;
    }

    /**
     * @param array<string, mixed> $payload
     */
    private function error(mixed $message, int $httpStatus, array $payload = []): JsonResult
    {
        $result = $this->jsonFactory->create();
        $result->setHttpResponseCode($httpStatus);

        return $result->setData(array_merge(['success' => false, 'message' => (string) $message], $payload));
    }
}
