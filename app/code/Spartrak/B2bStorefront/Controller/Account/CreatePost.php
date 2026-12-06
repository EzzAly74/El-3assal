<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\B2bStorefront\Controller\Account;

use Magento\Framework\App\Action\Context;
use Magento\Framework\Controller\Result\JsonFactory;
use Magento\Framework\Data\Form\FormKey;
use Magento\Framework\HTTP\PhpEnvironment\RemoteAddress;
use Magento\Store\Model\StoreManagerInterface;
use Psr\Log\LoggerInterface;
use Spartrak\B2b\Model\Application\Draft;
use Spartrak\CustomerAuth\Controller\Account\CreatePost as PhoneSignup;
use Spartrak\CustomerAuth\Model\Customer\Authenticator;
use Spartrak\CustomerAuth\Model\Customer\Registrar;
use Spartrak\CustomerAuth\Model\Phone\Normalizer;

/**
 * POST /business/account/createPost — the wizard's Step 2 "بيانات الدخول".
 *
 * Body: everything phone-auth/account/createPost takes (phone,
 * verification_token, firstname, lastname, password, password_confirmation),
 * plus account_type; form_key.
 *
 * HANDOVER OPTION (b), as decided 2026-12-02: a dedicated B2B endpoint that
 * goes through the same Registrar, so OTP stays the only way to create an
 * account and B2C signup carries no B2B branching. It EXTENDS the B2C
 * controller rather than repeating it: every rule there (names, password
 * confirmation, token redemption, session start, fresh form key) applies here
 * unchanged, and the only addition is the business-draft attributes, written
 * in the same save as the account.
 *
 * The first and last name collected here ARE the business contact person
 * (the client removed "اسم المسؤول" from Step 3, 2026-12-02).
 */
class CreatePost extends PhoneSignup
{
    public function __construct(
        Context $context,
        JsonFactory $jsonFactory,
        Normalizer $phoneNormalizer,
        StoreManagerInterface $storeManager,
        LoggerInterface $logger,
        RemoteAddress $remoteAddress,
        Registrar $registrar,
        Authenticator $authenticator,
        FormKey $formKey,
        private readonly Draft $draft
    ) {
        parent::__construct(
            $context,
            $jsonFactory,
            $phoneNormalizer,
            $storeManager,
            $logger,
            $remoteAddress,
            $registrar,
            $authenticator,
            $formKey
        );
    }

    /**
     * Opens the business draft for the chosen account type. An invalid type
     * throws before the account exists, so no half-made account is left.
     *
     * @inheritDoc
     */
    protected function additionalCustomAttributes(): array
    {
        return $this->draft->openingAttributes($this->getPostString('account_type'));
    }
}
