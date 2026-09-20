<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\CustomerAccount\Controller\Account;

use Magento\Customer\Model\Session as CustomerSession;
use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\Controller\Result\JsonFactory;
use Magento\Framework\Controller\ResultInterface;
use Spartrak\CustomerAccount\Model\Account\EmailAvailability;

/**
 * Answers one question for the account card, while the shopper is still
 * typing: is this address already registered to another account?
 *
 * ===========================================================================
 * WHY IT EXISTS
 * ===========================================================================
 * REPORTED DEFECT: changing the email to one another account owns produced a
 * page-wide English banner, a lost session, and a form that looked untouched.
 * The session and the message are fixed at the submit
 * (Plugin\Customer\RejectTakenEmail) — but the shopper still had to fill in
 * their current password, submit the whole card and load a new page to be told
 * a fact the store knew the moment they finished typing.
 *
 * So the card asks here on the way past. A taken address is marked under the
 * field before the confirm dialog ever opens, which means the password is never
 * collected for a change that was always going to be refused.
 *
 * ===========================================================================
 * WHAT IT IS NOT
 * ===========================================================================
 * IT IS NOT THE VALIDATION. It is a preview of one. The submit runs the same
 * check again through the same Model\Account\EmailAvailability, and core runs
 * its own at the save, because a live check can be raced by a registration that
 * lands a second later, scripted around, or simply not run at all when
 * JavaScript is off. Nothing here is remembered, granted or written — it
 * returns a boolean.
 *
 * WITH JAVASCRIPT OFF the card behaves exactly as it did: the address posts,
 * the submit refuses it, and the same sentence renders under the same field
 * from the server. That is why the message is not composed in the browser.
 *
 * ===========================================================================
 * WHAT IT DISCLOSES, AND TO WHOM
 * ===========================================================================
 * It answers only for a SIGNED-IN customer, and only about their own website's
 * scope. There is no parameter that selects an account: the customer comes from
 * the session and never from the request, so it cannot be pointed at somebody
 * else's.
 *
 * The form key is required. This implements HttpPostActionInterface and NOT
 * CsrfAwareActionInterface, so Magento\Framework\App\Request\CsrfValidator
 * validates the key on every POST (CLAUDE.md section 17) — a page on another
 * origin cannot drive it.
 *
 * It therefore discloses nothing that the account form does not already
 * disclose to the same authenticated actor one submit later, in the refusal
 * this previews. That is the same trade RejectTakenEmail's header records, and
 * it is the reason this endpoint could be added without widening it: the fact
 * is already reachable, this only makes it reachable without a page load.
 *
 * It is deliberately NOT core's `V1/customers/isEmailAvailable`, which is
 * anonymous and which core gates behind
 * `checkout/options/enable_guest_checkout_login` for exactly that reason.
 */
class CheckEmail implements HttpPostActionInterface
{
    public function __construct(
        private readonly RequestInterface $request,
        private readonly JsonFactory $resultJsonFactory,
        private readonly CustomerSession $session,
        private readonly EmailAvailability $availability
    ) {
    }

    /**
     * @return ResultInterface
     */
    public function execute()
    {
        $result = $this->resultJsonFactory->create();
        $customerId = (int) $this->session->getCustomerId();

        if (!$this->session->isLoggedIn() || $customerId <= 0) {
            // The card is only reachable from an authenticated page, so this
            // means the session went away underneath it. `available` is omitted
            // rather than guessed: the caller treats a missing answer as "not
            // checked" and leaves the field alone.
            return $result->setHttpResponseCode(401)->setData([
                'message' => (string) __('Your session has expired. Please sign in and try again.'),
            ]);
        }

        $email = (string) $this->request->getParam('email');

        if (trim($email) === '') {
            // An empty box is not a clash, and it is not this endpoint's job to
            // say so — core's own customer form validation owns "required" and
            // "malformed", and duplicating either here would put two
            // implementations of the same message on the same field.
            return $result->setData(['available' => true]);
        }

        if ($this->availability->isTakenByAnother($email, $customerId)) {
            return $result->setData([
                'available' => false,
                // From the model, so this sentence and the one the submit
                // renders are the same string in the same dictionary — and so
                // it arrives already translated into the store's locale rather
                // than being composed in the browser.
                'message' => (string) $this->availability->getTakenMessage(),
            ]);
        }

        return $result->setData(['available' => true]);
    }
}
