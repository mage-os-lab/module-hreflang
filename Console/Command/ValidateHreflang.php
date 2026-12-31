<?php
declare(strict_types=1);

namespace MageOS\Hreflang\Console\Command;

use MageOS\Hreflang\Model\HreflangCodeResolver;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Store\Model\ScopeInterface;
use Magento\Store\Model\StoreManagerInterface;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

class ValidateHreflang extends Command
{
    private const OPTION_STORE = 'store';

    public function __construct(
        private readonly StoreManagerInterface $storeManager,
        private readonly ScopeConfigInterface $scopeConfig,
        private readonly HreflangCodeResolver $hreflangCodeResolver
    ) {
        parent::__construct();
    }

    /**
     * @inheritdoc
     */
    protected function configure(): void
    {
        $this->setName('hreflang:validate')
            ->setDescription('Validate hreflang configuration across all stores (or a specific store).')
            ->addOption(
                self::OPTION_STORE,
                's',
                InputOption::VALUE_OPTIONAL,
                'Store ID to validate (defaults to all stores)',
                null
            );
    }

    /**
     * @inheritdoc
     */
    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $storeId = $input->getOption(self::OPTION_STORE);
        $stores = $storeId !== null
            ? [$this->storeManager->getStore((int) $storeId)]
            : $this->storeManager->getStores();

        $hasError = false;
        foreach ($stores as $store) {
            $output->writeln(sprintf(
                '<info>Store %d (%s)</info>',
                $store->getId(),
                $store->getName()
            ));

            $enabled = $this->scopeConfig->isSetFlag(
                'web/seo/use_hreflangs',
                ScopeInterface::SCOPE_STORE,
                $store->getId()
            );

            if (!$enabled) {
                $output->writeln('  <comment>Hreflang is disabled for this store.</comment>');
                continue;
            }

            $codes = $this->hreflangCodeResolver->getCodesForStore($store);
            if (empty($codes)) {
                $output->writeln('  <error>No hreflang codes resolved — check web/seo/hreflang config.</error>');
                $hasError = true;
                continue;
            }

            foreach ($codes as $code) {
                // ISO 639-1 language, optional ISO 15924 script, optional ISO 3166-1 alpha-2 region
                if (!preg_match('/^[a-z]{2}(-[a-z]{4})?(-[a-z]{2})?$/i', $code) && $code !== 'x-default') {
                    $output->writeln(sprintf(
                        '  <error>Invalid hreflang code: "%s"</error>',
                        $code
                    ));
                    $hasError = true;
                } else {
                    $output->writeln(sprintf('  Locale code: <info>%s</info>', $code));
                }
            }

            $sitemapEnabled = $this->scopeConfig->isSetFlag(
                'web/seo/use_sitemap_hreflangs',
                ScopeInterface::SCOPE_STORE,
                $store->getId()
            );
            $output->writeln(sprintf(
                '  Sitemap hreflangs: %s',
                $sitemapEnabled ? '<info>enabled</info>' : '<comment>disabled</comment>'
            ));
        }

        return $hasError ? Command::FAILURE : Command::SUCCESS;
    }
}
