<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\CustomerAccount\Plugin\Customer;

use Magento\Customer\Api\CustomerRepositoryInterface;
use Magento\Customer\Controller\Account\EditPost;
use Magento\Customer\Model\Session as CustomerSession;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\Controller\Result\RedirectFactory;
use Magento\Framework\Data\Form\FormKey\Validator as FormKeyValidator;
use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Exception\NoSuchEntityException;
use Magento\Framework\Message\ManagerInterface as MessageManager;
use Spartrak\CustomerAccount\Model\Account\FieldErrors;
use Spartrak\CustomerAuth\Model\Customer\PlaceholderEmail;

/**
 * Clearing the email on the account card means "I have no email", which on
 * this storefront is a real state: a phone account's email is its placeholder
 * (Spartrak\CustomerAuth\Model\Customer\PlaceholderEmail), and the card already
 * shows a placeholder as "no email".
 *
 * ===========================================================================
 * THE REPORTED DEFECT
 * ===========================================================================
 * "Removing the email logs me out, or sometimes lands on a failed page."
 *
 * The cleared field was posted to core as `email=""` with `change_email=1`.
 * Core checked the password, then — in processChangeEmailRequest(), BEFORE
 * saving — stamped the session cutoff that signs every device out, and only
 * then tried to save an empty email, which the customer resource refuses. So
 * the change failed and the shopper was signed out anyway: in production mode
 * the next request's CutoffValidator sends them to the home page signed out;
 * in developer mode it renders the SessionException. Same bug, two faces.
 * (KeepSessionAfterEmailChange tries to repair the stamp, and the half of that
 * which failed is fixed there.)
 *
 * ===========================================================================
 * WHAT A CLEARED EMAIL NOW MEANS
 * ===========================================================================
 *   the account has a real email   the email reverts to the account's own
 *                                  phone placeholder. Still `change_email`, so
 *                                  core still demands the current password —
 *                                  dropping a contact address is a change to
 *                                  the account and is authenticated like one.
 *   it already has no real email   nothing to change: `change_email` is
 *                                  withdrawn, so core neither asks for the
 *                                  password nor stamps the cutoff, and every
 *                                  other edit on the card saves normally.
 *   it has no phone either         refused before core runs, on the field,
 *                                  with the shopper's other edits kept — the
 *                                  same shape as RejectTakenEmail. An account
 *                                  with neither has nothing to sign in with
 *                                  or be reached on.
 *
 * Runs BEFORE RejectTakenEmail (see etc/frontend/di.xml): it decides what the
 * posted email IS, and everything after it — the availability check, core,
 * KeepSessionAfterEmailChange — then sees that value.
 */
class RevertClearedEmailToPlaceholder
{
    private const ATTRIBUTE_PHONE = 'phone_number';

    public function __construct(
        private readonly RequestInterface $request,
        private readonly FormKeyValidator $formKeyValidator,
        private readonly CustomerSession $session,
        private readonly CustomerRepositoryInterface $customerRepository,
        private readonly PlaceholderEmail $placeholderEmail,
        private readonly FieldErrors $fieldErrors,
        private readonly MessageManager $messageManager,
        private readonly RedirectFactory $redirectFactory
    ) {
    }

    /**
     * @param EditPost $subject
     * @param callable $proceed
     * @return \Magento\Framework\Controller\ResultInterface|mixed
     */
    public function aroundExecute(EditPost $subject, callable $proceed)
    {
        if (!$this->isEmailCleared()) {
            return $proceed();
        }

        try {
            $customer = $this->customerRepository->getById((int) $this->session->getCustomerId());
        } catch (NoSuchEntityException | LocalizedException $e) {
            // Nothing to decide for a customer that cannot be loaded; core's
            // own handling of that request is the right one.
            return $proceed();
        }

        $storeId = (int) $customer->getStoreId();

        if ($this->placeholderEmail->isPlaceholder($customer->getEmail(), $storeId)) {
            // `''` rather than null: Http::getParam() falls through to the POST
            // value when a user param is null, and the POST still says `1`.
            $this->request->setParam('change_email', '');

            return $proceed();
        }

        $phoneAttribute = $customer->getCustomAttribute(self::ATTRIBUTE_PHONE);
        $phone = $phoneAttribute !== null ? trim((string) $phoneAttribute->getValue()) : '';

        if ($phone === '') {
            $message = __('Please enter your email address. Your account has no phone number to use instead.');
            $this->fieldErrors->set('email', $message);
            $this->messageManager->addErrorMessage((string) $message);
            $this->session->setCustomerFormData($this->request->getPostValue());

            return $this->redirectFactory->create()->setPath('*/*/edit');
        }

        // A user param, so both core's getParam('email') and the form
        // extractor's getParams() read it ahead of the posted empty value.
        $this->request->setParam('email', $this->placeholderEmail->generate($phone, $storeId));

        return $proceed();
    }

    /**
     * An email change whose new value is empty. Every "no" hands the request to
     * core unchanged.
     */
    private function isEmailCleared(): bool
    {
        if (!$this->request->isPost() || !$this->formKeyValidator->validate($this->request)) {
            return false;
        }

        if (!$this->request->getParam('change_email')) {
            return false;
        }

        return trim((string) $this->request->getParam('email')) === '';
    }
}
