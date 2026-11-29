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

    private function __construct()
    {
    }
}
