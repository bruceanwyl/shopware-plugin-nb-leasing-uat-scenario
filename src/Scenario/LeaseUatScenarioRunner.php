<?php declare(strict_types=1);

namespace Nb\LeasingUatScenario\Scenario;

use Nb\Leasing\Installer\NbLeasingCatalogMetadataInstaller;
use Nb\LeasingDemoData\Demo\DemoLeaseSeeder;
use Nb\LeasingDemoData\Demo\DemoSeedSalesChannelIds;
use Nb\LeasingDemoData\Demo\DemoSeedShopContext as LeaseDemoSeedShopContext;
use Nb\LeasingDemoData\Demo\LeaseFixtureLoader;
use Nb\RealEstateDemoData\Demo\EstateSiteLocationSeeder;
use Nb\RealEstateDemoData\Demo\EstateSleepingSpaceSeeder;
use Shopware\Core\Content\Category\CategoryCollection;
use Shopware\Core\Defaults;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\DataAbstractionLayer\EntityRepository;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Criteria;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Filter\EqualsFilter;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Filter\RangeFilter;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Sorting\FieldSorting;
use Shopware\Core\System\SalesChannel\SalesChannelCollection;
use Shopware\Core\System\SystemConfig\SystemConfigService;
use Shopware\Core\System\Tax\TaxCollection;
use Symfony\Component\Console\Style\SymfonyStyle;

final class LeaseUatScenarioRunner
{
    /**
     * @param EntityRepository<CategoryCollection> $categoryRepository
     * @param EntityRepository<SalesChannelCollection> $salesChannelRepository
     * @param EntityRepository<TaxCollection> $taxRepository
     */
    public function __construct(
        private readonly LeaseUatScenarioRegistry $scenarioRegistry,
        private readonly LeaseUatScenarioResetService $resetService,
        private readonly ?LeaseFixtureLoader $leaseFixtureLoader,
        private readonly ?NbLeasingCatalogMetadataInstaller $leasingCatalogMetadataInstaller,
        private readonly EntityRepository $categoryRepository,
        private readonly EntityRepository $salesChannelRepository,
        private readonly EntityRepository $taxRepository,
        private readonly SystemConfigService $systemConfigService,
        private readonly ?DemoLeaseSeeder $demoLeaseSeeder,
        private readonly ?EstateSiteLocationSeeder $estateSiteLocationSeeder,
        private readonly ?EstateSleepingSpaceSeeder $estateSleepingSpaceSeeder,
    ) {
    }

    public function run(string $scenarioId, SymfonyStyle $io): ?string
    {
        $definition = $this->scenarioRegistry->get($scenarioId);
        $context = Context::createDefaultContext();

        $io->title(sprintf('NbLeasingUatScenario: %s (%s)', $definition->id, $definition->leaseUatId));
        $io->text($definition->title);
        $io->note(sprintf('Mode: %s', $definition->mode->value));

        $this->resetService->reset($context, $io);
        $this->seedCatalogueSiteLocations($context, $io);
        $this->seedCatalogueSleepingSpaces($context, $io);

        if ($definition->mode === LeaseUatScenarioMode::Reset) {
            $io->success(sprintf(
                'Scenario "%s" reset complete. Environment has no products, orders, or cart locks. Shared site locations and sleeping areas are seeded for linking in Admin.',
                $definition->id,
            ));

            return null;
        }

        return $this->seed($definition, $context, $io);
    }

    private function seedCatalogueSiteLocations(Context $context, SymfonyStyle $io): void
    {
        if ($this->estateSiteLocationSeeder === null) {
            $io->warning(
                'NbRealEstateDemoData site-location seeder unavailable. Install/activate NbRealEstateDemoData to seed shared locations for Admin linking.',
            );

            return;
        }

        $io->section('Seed shared estate site locations (catalogue only)');
        $count = $this->estateSiteLocationSeeder->seedAll($context, $io);
        $io->note(sprintf('Upserted %d shared site location(s). Not linked to products.', $count));
    }

    private function seedCatalogueSleepingSpaces(Context $context, SymfonyStyle $io): void
    {
        if ($this->estateSleepingSpaceSeeder === null) {
            $io->warning(
                'NbRealEstateDemoData sleeping-space seeder unavailable. Install/activate NbRealEstateDemoData to seed shared sleeping areas for Admin linking.',
            );

            return;
        }

        $io->section('Seed shared estate sleeping areas (catalogue only)');
        $count = $this->estateSleepingSpaceSeeder->seedAll($context, $io);
        $io->note(sprintf('Upserted %d shared sleeping area(s). Not linked to products until lease fixtures assign them.', $count));
    }

    private function seed(LeaseUatScenarioDefinition $definition, Context $context, SymfonyStyle $io): ?string
    {
        $leaseSlugs = $definition->listingSlugs;
        if ($leaseSlugs === []) {
            throw new \RuntimeException(sprintf('Scenario "%s" is missing lease fixture slugs.', $definition->id));
        }

        if (
            $this->leaseFixtureLoader === null
            || $this->leasingCatalogMetadataInstaller === null
            || $this->demoLeaseSeeder === null
        ) {
            throw new \RuntimeException(
                'Lease seed scenarios require NbLeasingDemoData to be installed and active.',
            );
        }

        $io->note(sprintf('Lease fixture slug(s): %s', implode(', ', $leaseSlugs)));

        $this->leasingCatalogMetadataInstaller->bootstrap($context);
        $io->note('Bootstrapped lease catalog metadata (CMS layouts).');

        $salesChannelIds = DemoSeedSalesChannelIds::all($this->salesChannelRepository, $context);
        $salesChannelId = $salesChannelIds[0];
        $shop = new LeaseDemoSeedShopContext(
            $context,
            $salesChannelId,
            $salesChannelIds,
            $this->getDefaultCurrencyId($context, $salesChannelId),
            $this->getDefaultTaxId($context),
            $this->getHomeCategoryId($context, $io),
            Defaults::LANGUAGE_SYSTEM,
        );

        $slugToProductId = [];
        foreach ($leaseSlugs as $slug) {
            $fixture = $this->leaseFixtureLoader->load($slug);
            if ($fixture->siteLocationKey !== null && $this->estateSiteLocationSeeder !== null) {
                $this->estateSiteLocationSeeder->seedKey($fixture->siteLocationKey, $context, $io);
            }
            if ($this->estateSleepingSpaceSeeder !== null) {
                foreach ($fixture->sleepingSpaceKeys as $sleepingSpaceKey) {
                    $this->estateSleepingSpaceSeeder->seedKey($sleepingSpaceKey, $context, $io);
                }
            }
            $this->demoLeaseSeeder->seed($fixture, $shop, $io);
            $slugToProductId[$slug] = $fixture->ids->productId;
        }

        $primarySlug = $leaseSlugs[\count($leaseSlugs) - 1];

        $io->success(sprintf(
            'Scenario "%s" reset and seeded. Product(s): %s.',
            $definition->id,
            implode('; ', array_map(
                static fn (string $slug, string $productId): string => sprintf('%s (%s)', $productId, $slug),
                array_keys($slugToProductId),
                array_values($slugToProductId),
            )),
        ));

        return $slugToProductId[$primarySlug] ?? null;
    }

    private function getDefaultTaxId(Context $context): string
    {
        $criteria = new Criteria();
        $criteria->addFilter(new RangeFilter('taxRate', [RangeFilter::GT => 0]));
        $criteria->addSorting(new FieldSorting('position', FieldSorting::ASCENDING));
        $criteria->setLimit(1);
        $taxId = $this->taxRepository->searchIds($criteria, $context)->firstId();
        if ($taxId !== null) {
            return $taxId;
        }

        $fallback = new Criteria();
        $fallback->setLimit(1);
        $taxId = $this->taxRepository->searchIds($fallback, $context)->firstId();
        if ($taxId === null) {
            throw new \RuntimeException('No tax records found in Shopware.');
        }

        return $taxId;
    }

    private function getDefaultCurrencyId(Context $context, string $salesChannelId): string
    {
        $criteria = new Criteria([$salesChannelId]);
        $channel = $this->salesChannelRepository->search($criteria, $context)->get($salesChannelId);
        if ($channel !== null) {
            $fromChannel = $channel->getCurrencyId();
            if ($fromChannel !== '') {
                return $fromChannel;
            }
        }

        $fromConfig = $this->systemConfigService->get('core.currency');
        if (\is_string($fromConfig) && $fromConfig !== '') {
            return $fromConfig;
        }

        return Defaults::CURRENCY;
    }

    private function getHomeCategoryId(Context $context, SymfonyStyle $io): ?string
    {
        $criteria = new Criteria();
        $criteria->addFilter(new EqualsFilter('name', 'Home'));
        $criteria->setLimit(1);
        $homeId = $this->categoryRepository->searchIds($criteria, $context)->firstId();
        if ($homeId !== null) {
            return $homeId;
        }

        $fallbackId = $this->categoryRepository->searchIds((new Criteria())->setLimit(1), $context)->firstId();
        if ($fallbackId !== null) {
            $io->warning('Category "Home" not found. Assigned seeded product to the first available category.');

            return $fallbackId;
        }

        $io->warning('No category found. Seeded product will not be assigned to a category.');

        return null;
    }
}
