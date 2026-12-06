<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\CustomerAuth\Exception;

use Magento\Framework\Phrase;

/**
 * Signup was asked to verify a number that already has an account.
 *
 * A distinct type so the JSON envelope can carry a stable `reason`
 * (AbstractJsonAction): the B2B join wizard answers this case with its own
 * state — a sign-in prompt box (Figma 1618:54085) — and must not have to
 * recognise it by matching translated message text.
 */
class PhoneAlreadyRegisteredException extends FieldValidationException
{
    public const REASON = 'phone_registered';

    public function __construct(?Phrase $phrase = null, ?\Exception $cause = null)
    {
        parent::__construct(
            $phrase ?? __('An account already exists for this phone number. Please sign in instead.'),
            'phone',
            $cause
        );
    }
}
