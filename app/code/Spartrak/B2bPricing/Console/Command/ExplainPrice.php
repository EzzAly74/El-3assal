<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\B2bPricing\Console\Command;

use Magento\Customer\Model\ResourceModel\Customer\CollectionFactory as CustomerCollectionFactory;
use Magento\Framework\Console\Cli;
use Magento\Framework\Exception\LocalizedException;
use Spartrak\B2bPricing\Model\Diagnostics\PriceExplanation;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * bin/magento spartrak:b2b:explain-price <customer id or email> <sku>
 *
 * Prints why a customer pays what they pay for one product, link by link
 * (Model\Diagnostics\PriceExplanation), and exits non-zero when a link is
 * broken. Rendering only: every decision is the service's.
 *
 * The service arrives through a proxy (etc/di.xml): bin/magento builds every
 * registered command on every run, and this one's dependencies should not be
 * paid for by `cache:flush`.
 */
class ExplainPrice extends Command
{
    private const CUSTOMER = 'customer';
    private const SKU = 'sku';
    private const FLUSH = 'flush-group-map';

    public function __construct(
        private readonly PriceExplanation $explanation,
        private readonly CustomerCollectionFactory $customerCollectionFactory
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->setName('spartrak:b2b:explain-price')
            ->setDescription('Explain the price a customer pays for a product, and which link is broken if it is wrong')
            ->addArgument(self::CUSTOMER, InputArgument::REQUIRED, 'Customer id or email')
            ->addArgument(self::SKU, InputArgument::REQUIRED, 'Product SKU')
            ->addOption(
                self::FLUSH,
                null,
                InputOption::VALUE_NONE,
                'Drop the cached B2B group map first (tells a stale cache apart from wrong data)'
            );
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        try {
            $lines = $this->explanation->explain(
                $this->customerId((string) $input->getArgument(self::CUSTOMER)),
                (string) $input->getArgument(self::SKU),
                (bool) $input->getOption(self::FLUSH)
            );
        } catch (LocalizedException $e) {
            $output->writeln('<error>' . $e->getMessage() . '</error>');

            return Cli::RETURN_FAILURE;
        }

        $problems = 0;

        foreach ($lines as $line) {
            $mark = match ($line['status']) {
                PriceExplanation::OK => '<info>OK </info>',
                PriceExplanation::PROBLEM => '<error>!! </error>',
                default => '   ',
            };
            $output->writeln(sprintf('%s %-20s %s', $mark, $line['label'], $line['value']));

            if ($line['hint'] !== '') {
                $output->writeln(str_repeat(' ', 25) . '<comment>' . $line['hint'] . '</comment>');
            }

            $problems += $line['status'] === PriceExplanation::PROBLEM ? 1 : 0;
        }

        return $problems === 0 ? Cli::RETURN_SUCCESS : Cli::RETURN_FAILURE;
    }

    /**
     * @throws LocalizedException
     */
    private function customerId(string $value): int
    {
        if (ctype_digit($value)) {
            return (int) $value;
        }

        $ids = $this->customerCollectionFactory->create()
            ->addFieldToFilter('email', $value)
            ->getAllIds();

        if (count($ids) !== 1) {
            throw new LocalizedException(
                $ids === []
                    ? __('No customer has the email "%1".', $value)
                    : __('Several customers share "%1" (one per website); pass the customer id.', $value)
            );
        }

        return (int) reset($ids);
    }
}
