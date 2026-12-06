<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\B2b\Setup\Patch\Data;

use Magento\Framework\Escaper;
use Magento\Framework\Setup\ModuleDataSetupInterface;
use Magento\Framework\Setup\Patch\DataPatchInterface;
use Spartrak\B2b\Model\AccountType;
use Spartrak\B2b\Model\Form\Requirement;

/**
 * Day-one content for the two admin-managed parts of the application, so the
 * wizard works the moment the module is installed. From then on the client
 * owns both: B2B › Application Documents and B2B › Terms and Conditions.
 * Neither insert overwrites a row that already exists.
 *
 * DOCUMENTS — Figma Step 4 (1618:51804 company, 1618:52390 distributor):
 *   commercial register   required for both
 *   tax card              required for both
 *   authorization letter  optional for both
 *   trading licence       distributor only, optional
 * Labels are stored WITHOUT "*" or "(اختياري)": the storefront derives those
 * from the requirement, so changing a requirement can never leave a label
 * saying the opposite.
 *
 * TERMS — Figma's terms popup (1669:117643, "text from dashboard"), clause
 * numbers in English digits (user, 2026-12-02). Figma draws no distributor
 * text and its clauses speak of business accounts as a whole, so both types
 * start from the same text. One <section> per clause, a heading and a
 * paragraph, which the storefront stylesheet lays out.
 */
class SeedApplicationContent implements DataPatchInterface
{
    private const DOCUMENT_TYPES = [
        ['commercial_register', 'Commercial register copy', 'صورة السجل التجاري',
            Requirement::REQUIRED, Requirement::REQUIRED, 10],
        ['tax_card', 'Tax card copy', 'صورة البطاقة الضريبية',
            Requirement::REQUIRED, Requirement::REQUIRED, 20],
        ['authorization_letter', 'Authorization letter', 'خطاب تفويض',
            Requirement::OPTIONAL, Requirement::OPTIONAL, 30],
        ['trading_license', 'Trading licence', 'رخصة مزاولة النشاط',
            Requirement::HIDDEN, Requirement::OPTIONAL, 40],
    ];

    private const CLAUSES_AR = [
        ['1. التسجيل والمراجعة', 'البيانات والمستندات اللي بتبعتها لازم تكون صحيحة وسارية. فريق العسال بيراجع الطلب، وممكن يطلب منك مستندات إضافية.'],
        ['2. الأسعار والخصومات', 'أسعار حسابات الأعمال خاصة بصاحب الحساب ومش مسموح مشاركتها. الأسعار ممكن تتغير من غير إشعار مسبق.'],
        ['3. عروض الأسعار', 'عرض السعر بيتطبق على القطع والكميات اللي فيه بس، والقطع المتوفرة بتتضاف لسلتك لما توافق عليه.'],
        ['4. الدفع والتوصيل', 'الدفع والتوصيل حسب سياسات الدفع والشحن المعلنة على الموقع.'],
        ['5. إيقاف الحساب', 'من حق العسال يوقف الحساب لو البيانات طلعت غير صحيحة أو لو في إساءة استخدام.'],
    ];

    private const CLAUSES_EN = [
        ['1. Registration and review', 'The details and documents you send must be correct and valid. The ElAssal team reviews the application and may ask you for additional documents.'],
        ['2. Prices and discounts', 'Business-account prices are for the account holder only and may not be shared. Prices may change without prior notice.'],
        ['3. Quotations', 'A quotation applies only to the parts and quantities it lists. The available parts are added to your cart when you accept it.'],
        ['4. Payment and delivery', 'Payment and delivery follow the payment and shipping policies published on the site.'],
        ['5. Account suspension', 'ElAssal may suspend the account if the details prove incorrect or in case of misuse.'],
    ];

    public function __construct(
        private readonly ModuleDataSetupInterface $moduleDataSetup,
        private readonly Escaper $escaper
    ) {
    }

    /**
     * @inheritDoc
     */
    public static function getDependencies(): array
    {
        return [];
    }

    /**
     * @inheritDoc
     */
    public function getAliases(): array
    {
        return [];
    }

    /**
     * @inheritDoc
     */
    public function apply(): self
    {
        $connection = $this->moduleDataSetup->getConnection();
        $connection->startSetup();

        $typeTable = $this->moduleDataSetup->getTable('spartrak_b2b_document_type');

        foreach (self::DOCUMENT_TYPES as [$code, $labelEn, $labelAr, $company, $distributor, $sort]) {
            $connection->insertOnDuplicate(
                $typeTable,
                [
                    'code' => $code,
                    'label_en' => $labelEn,
                    'label_ar' => $labelAr,
                    'company_requirement' => $company,
                    'distributor_requirement' => $distributor,
                    'sort_order' => $sort,
                    'is_active' => 1,
                ],
                // Nothing to update: an existing row is the client's.
                ['code']
            );
        }

        $termsTable = $this->moduleDataSetup->getTable('spartrak_b2b_terms');

        foreach (AccountType::all() as $accountType) {
            $connection->insertOnDuplicate(
                $termsTable,
                [
                    'account_type' => $accountType,
                    'content_en' => $this->html(self::CLAUSES_EN),
                    'content_ar' => $this->html(self::CLAUSES_AR),
                ],
                ['account_type']
            );
        }

        $connection->endSetup();

        return $this;
    }

    /**
     * @param array<int, array{0: string, 1: string}> $clauses
     */
    private function html(array $clauses): string
    {
        $html = '';

        foreach ($clauses as [$heading, $body]) {
            $html .= '<section><h3>' . $this->escaper->escapeHtml($heading) . '</h3>'
                . '<p>' . $this->escaper->escapeHtml($body) . '</p></section>';
        }

        return $html;
    }
}
