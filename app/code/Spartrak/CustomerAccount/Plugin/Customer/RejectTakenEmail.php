<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\CustomerAccount\Plugin\Customer;

use Magento\Customer\Api\AccountManagementInterface;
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

/**
 * Refuses an email address that belongs to somebody else — BEFORE core starts
 * dismantling the shopper's session over it.
 *
 * ===========================================================================
 * WHAT WENT WRONG, IN CORE'S OWN ORDER OF OPERATIONS
 * ===========================================================================
 * Magento\Customer\Controller\Account\EditPost::execute() does this:
 *
 *     $isEmailChanged = $this->processChangeEmailRequest($customer);  // (1)
 *     ...
 *     $this->customerRepository->save($customerCandidate);            // (2)
 *
 * and (1) ends with `$this->sessionCleaner->clearFor($customerId)` — which
 * stamps `customer_entity.session_cutoff` and lets every one of that
 * customer's sessions invalidate ITSELF on its next request.
 *
 * (2) is where a duplicate email is caught, by the unique index, and it throws.
 * Core adds its message and redirects back to the form. The PHP session is
 * still signed in at that moment, so the page renders — and the moment the
 * shopper clicks anything, CutoffValidator compares the watermark that (1)
 * wrote against this browser's visitor record and destroys the session.
 *
 * SO: THE EMAIL CHANGE FAILED AND THE SHOPPER WAS SIGNED OUT ANYWAY. Core
 * spent the session before it knew whether it was buying anything.
 *
 * ===========================================================================
 * THE FIX IS TO ANSWER EARLIER, NOT TO REPAIR AFTERWARDS
 * ===========================================================================
 * `isEmailAvailable()` is Magento's own question for this, asked here before
 * core is entered at all. A taken address never reaches (1), so no watermark is
 * written, no session is spent, and the shopper stays exactly where they were
 * with a message against the field they typed it into.
 *
 * REPAIR IS STILL NEEDED AND STILL EXISTS. This check can lose a race, and it
 * is not the only thing that can make (2) throw — an observer syncing the
 * address onto the customer's orders can, and once did (see
 * KeepSessionAfterEmailChange's header). That plugin now also moves this
 * browser past a watermark core stamped for a change that then failed. The two
 * are layered deliberately: this one makes the COMMON case produce a good
 * message, that one makes EVERY case survive.
 *
 * ===========================================================================
 * ON ANSWERING BEFORE THE PASSWORD IS CHECKED
 * ===========================================================================
 * Core verifies `current_password` inside (1), so this necessarily answers
 * "that address is taken" without it. That discloses nothing new: Magento
 * publishes the same fact anonymously, both on the registration form and
 * through `POST /V1/customers/isEmailAvailable`, which core's own webapi.xml
 * exposes to guests.
 *
 * The alternative — authenticating here first — was rejected: core
 * authenticates again immediately afterwards, and a wrong password would then
 * count TWICE towards the account's lockout counter. A real regression, traded
 * for a fact that is already public.
 *
 * Nothing else about the request is touched. A wrong password still fails in
 * core, with core's message, and no email is written.
 */
class RejectTakenEmail
{
    public function __construct(
        private readonly RequestInterface $request,
        private readonly FormKeyValidator $formKeyValidator,
        private readonly CustomerSession $session,
        private readonly CustomerRepositoryInterface $customerRepository,
        private readonly AccountManagementInterface $accountManagement,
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
        if (!$this->isEmailTaken()) {
            return $proceed();
        }

        $message = __('This email address is already used by another account. Please enter a different one.');

        // Both, and they are not redundant. The banner is what a shopper who is
        // looking at the top of the page sees; the field error is what a
        // shopper looking at the form sees, and it is the one that says WHICH
        // field. See Model\Account\FieldErrors.
        $this->fieldErrors->set('email', $message);
        $this->messageManager->addErrorMessage((string) $message);

        // Core's own line, from the bottom of execute(). Without it the form
        // comes back holding the STORED values and the shopper's other edits —
        // their name, their typed address — are silently discarded along with
        // the rejected one.
        $this->session->setCustomerFormData($this->request->getPostValue());

        return $this->redirectFactory->create()->setPath('*/*/edit');
    }

    /**
     * Is this request trying to move the account onto an address that already
     * belongs to somebody else?
     *
     * Every "no" here hands the request straight to core, which is the safe
     * direction: this plugin can only ever refuse, so a question it cannot
     * answer is one core should answer instead.
     */
    private function isEmailTaken(): bool
    {
        if (!$this->request->isPost() || !$this->formKeyValidator->validate($this->request)) {
            // An invalid form key is core's refusal to make, not this plugin's.
            // Answering it here would mean a CSRF check with two
            // implementations, and this one would be the earlier.
            return false;
        }

        // What core requires before it will write the field at all
        // (populateNewCustomerDataObject restores the stored address without
        // it), so its absence means no email is being changed.
        if (!$this->request->getParam('change_email')) {
            return false;
        }

        $email = trim((string) $this->request->getParam('email'));

        if ($email === '') {
            // An empty or malformed address is a FORMAT failure, and core's own
            // customer form validation already reports it as one.
            return false;
        }

        $customerId = (int) $this->session->getCustomerId();

        if ($customerId <= 0) {
            return false;
        }

        try {
            $customer = $this->customerRepository->getById($customerId);
        } catch (NoSuchEntityException | LocalizedException) {
            return false;
        }

        // Re-submitting your own address is not a clash. Compared
        // case-insensitively because that is how the unique index behaves — the
        // column is a case-insensitive collation — so `A@b.com` and `a@b.com`
        // are the same account to Magento and must be to this.
        if (strcasecmp($email, (string) $customer->getEmail()) === 0) {
            return false;
        }

        try {
            return !$this->accountManagement->isEmailAvailable($email, (int) $customer->getWebsiteId());
        } catch (LocalizedException) {
            // The question could not be asked. Let core try the save and report
            // whatever it finds; silently refusing a legitimate change would be
            // the worse failure.
            return false;
        }
    }
}
