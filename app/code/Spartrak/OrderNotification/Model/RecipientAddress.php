<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\OrderNotification\Model;

use Magento\Framework\Exception\LocalizedException;
use Magento\Framework\Validator\EmailAddress;

/**
 * The rule for the alert recipient — the "complete email validation" the
 * business asked for — in one place, used when the admin saves the field and
 * again by the sender before every email (a value written straight into
 * core_config_data never passed the admin form).
 *
 *   - exactly ONE address: no commas, semicolons, spaces or line breaks. Line
 *     breaks matter beyond tidiness: a CR/LF in a header value is how header
 *     injection starts;
 *   - at most 254 characters (RFC 5321's path limit);
 *   - a valid local part AND a real domain: Magento's EmailAddress validator
 *     (Laminas underneath) with the top-level-domain check switched ON, so
 *     "orders@company" or "orders@company.c0m" are refused, not just a missing @.
 *
 * No DNS/MX lookup: that would make saving the config depend on the network.
 */
class RecipientAddress
{
    private const MAX_LENGTH = 254;

    public function __construct(
        private readonly EmailAddress $validator
    ) {
    }

    /**
     * @return string the address, trimmed
     * @throws LocalizedException when it is not exactly one valid address
     */
    public function normalise(string $value): string
    {
        $address = trim($value);

        if ($address === '') {
            throw new LocalizedException(__('Enter the email address the new order alerts should be sent to.'));
        }

        if (preg_match('/[\s,;]/u', $address) === 1) {
            throw new LocalizedException(__('Enter one email address only, without spaces, commas or semicolons.'));
        }

        if (mb_strlen($address) > self::MAX_LENGTH) {
            throw new LocalizedException(__('The email address is too long (at most %1 characters).', self::MAX_LENGTH));
        }

        $this->validator->setValidateTld(true);

        if (!$this->validator->isValid($address)) {
            throw new LocalizedException(__('"%1" is not a valid email address.', $address));
        }

        return $address;
    }
}
