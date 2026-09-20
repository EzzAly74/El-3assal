<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\CustomerAccount\Model\Account;

use Magento\Customer\Model\Session as CustomerSession;
use Magento\Framework\Phrase;
use Magento\Framework\View\Element\Block\ArgumentInterface;

/**
 * A validation failure, carried across a redirect and rendered UNDER THE FIELD
 * THAT CAUSED IT.
 *
 * ===========================================================================
 * WHY THIS EXISTS AT ALL
 * ===========================================================================
 * The account card is a full-page POST to customer/account/editPost, and every
 * way that controller can fail ends the same: a string on the message manager
 * and a redirect back to the form. A page-wide banner is all core has, and for
 * a form with five fields it is the wrong shape of answer — it says what went
 * wrong and not WHERE, so the shopper has to work out which of their edits the
 * store objected to.
 *
 * REPORTED DEFECT: changing the email to one another account already uses
 * produced exactly that — a banner, in English, truncated to its first line,
 * with the email field looking untouched beside it.
 *
 * ===========================================================================
 * THE SESSION, BECAUSE THE REDIRECT IS CORE'S AND IS NOT NEGOTIABLE
 * ===========================================================================
 * Nothing survives a 302 except the session, which is why core puts the posted
 * values there too (`setCustomerFormData`). This sits beside that data and is
 * read by the same render that repopulates the inputs from it, so the value
 * and the complaint about it arrive together.
 *
 * ONE-SHOT, and that is the whole contract: `take()` reads and clears. An error
 * left in the session would reappear on the shopper's next visit to the form,
 * attached to a value they have since corrected — which is worse than no error,
 * because it is a false one.
 *
 * ===========================================================================
 * IT IS A MODEL THAT A BLOCK MAY HOLD, NOT A VIEW MODEL THAT A PLUGIN WRITES
 * ===========================================================================
 * Both ends need it: a controller plugin records the failure, the template
 * renders it. It implements ArgumentInterface so the layout can hand it
 * straight to the block without a second class that only forwards — but it
 * lives under Model/ because a store that a controller writes to is not a view
 * concern, and calling it a ViewModel would have made the plugin look as though
 * it were reaching into the presentation layer.
 */
class FieldErrors implements ArgumentInterface
{
    /**
     * Namespaced, because Magento\Framework\Session\SessionManager is one flat
     * bag of magic getters shared by every module on the request.
     */
    private const SESSION_KEY = 'spartrak_account_field_errors';

    public function __construct(
        private readonly CustomerSession $session
    ) {
    }

    /**
     * Record a failure against one field of the account form.
     *
     * @param string $field the input's `name`, so the template and this cannot
     *                      disagree about which control is at fault
     */
    public function set(string $field, Phrase|string $message): void
    {
        $errors = $this->all();
        $errors[$field] = (string) $message;

        $this->session->setData(self::SESSION_KEY, $errors);
    }

    /**
     * The message for one field, removed as it is read.
     *
     * Removing the WHOLE bag once it is empty rather than leaving an empty
     * array behind: the session is serialised into storage on every request,
     * and a key that is only ever true for one render should not outlive it.
     */
    public function take(string $field): ?string
    {
        $errors = $this->all();

        if (!isset($errors[$field])) {
            return null;
        }

        $message = (string) $errors[$field];
        unset($errors[$field]);

        if ($errors === []) {
            $this->session->unsetData(self::SESSION_KEY);
        } else {
            $this->session->setData(self::SESSION_KEY, $errors);
        }

        return $message;
    }

    /**
     * @return array<string, string>
     */
    private function all(): array
    {
        $errors = $this->session->getData(self::SESSION_KEY);

        return is_array($errors) ? $errors : [];
    }
}
