<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\B2b\Model\Customer;

/**
 * The customer attribute codes this module owns, named once.
 *
 * Every layer touches these strings — the setup patch that creates them, the
 * reader that pulls them off a CustomerInterface, the admin form, the grid
 * columns, the application listing's collection filter and the SQL in
 * Spartrak_B2bPricing. A typo in any one of them fails silently, because
 * getCustomAttribute() on an unknown code returns null rather than throwing.
 *
 * So they live here, and nowhere else is allowed to spell them out.
 */
final class Attributes
{
    public const ACCOUNT_TYPE = 'b2b_account_type';

    public const STATUS = 'b2b_status';

    public const COMPANY_NAME = 'b2b_company_name';

    public const TAX_ID = 'b2b_tax_id';

    public const COMMERCIAL_REGISTER = 'b2b_commercial_register';

    public const CONTACT_PERSON = 'b2b_contact_person';

    public const BUSINESS_PHONE = 'b2b_business_phone';

    public const REJECTION_REASON = 'b2b_rejection_reason';

    public const REVIEWED_AT = 'b2b_reviewed_at';

    public const REVIEWED_BY = 'b2b_reviewed_by';

    /*
     * Added for the storefront wizard (Figma 1618:51607 "بيانات النشاط" and
     * 1618:51804 "المستندات"); registered by
     * Setup\Patch\Data\AddApplicationFormAttributes. Same rule as above:
     * adminhtml_customer only, written server-side after validation.
     */

    /** رقم التفويض — shown and required per account type from config. */
    public const AUTHORIZATION_NUMBER = 'b2b_authorization_number';

    /** المحافظة — a directory_country_region id for the store's country. */
    public const GOVERNORATE = 'b2b_governorate';

    public const ADDRESS = 'b2b_address';

    /**
     * البريد الإلكتروني للنشاط. A real address the shopper chose, unlike the
     * account email, which is synthesized from the phone number
     * (Spartrak_CustomerAuth PlaceholderEmail) and never receives mail.
     */
    public const BUSINESS_EMAIL = 'b2b_business_email';

    /** When the draft became pending. */
    public const SUBMITTED_AT = 'b2b_submitted_at';

    /** When the shopper ticked "أوافق على شروط وأحكام حسابات الأعمال". */
    public const TERMS_ACCEPTED_AT = 'b2b_terms_accepted_at';

    private function __construct()
    {
    }

    /**
     * Every attribute that belongs to the business account, for the one place
     * that has to remove them all: cancelling the account
     * (Application\Cancellation). A new attribute added above must be added
     * here too, or a cancelled account would keep it.
     *
     * @return string[]
     */
    public static function application(): array
    {
        return [
            self::ACCOUNT_TYPE,
            self::STATUS,
            self::COMPANY_NAME,
            self::TAX_ID,
            self::COMMERCIAL_REGISTER,
            self::CONTACT_PERSON,
            self::BUSINESS_PHONE,
            self::REJECTION_REASON,
            self::REVIEWED_AT,
            self::REVIEWED_BY,
            self::AUTHORIZATION_NUMBER,
            self::GOVERNORATE,
            self::ADDRESS,
            self::BUSINESS_EMAIL,
            self::SUBMITTED_AT,
            self::TERMS_ACCEPTED_AT,
        ];
    }
}
