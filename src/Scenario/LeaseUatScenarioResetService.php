<?php declare(strict_types=1);

namespace Nb\LeasingUatScenario\Scenario;

use Nb\Leasing\Core\Content\NbLeaseBooking\NbLeaseBookingCollection;
use Nb\Leasing\Core\Content\NbLeaseCartLock\NbLeaseCartLockCollection;
use Nb\RealEstate\Core\Content\NbEstateDailyOccupancy\NbEstateDailyOccupancyCollection;
use Nb\RealEstate\Core\Content\NbEstateResourcePool\NbEstateResourcePoolCollection;
use Shopware\Core\Checkout\Order\OrderCollection;
use Shopware\Core\Content\Product\ProductCollection;
use Shopware\Core\Defaults;
use Shopware\Core\Framework\Context;
use Shopware\Core\Framework\DataAbstractionLayer\EntityRepository;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Criteria;
use Shopware\Core\Framework\DataAbstractionLayer\Search\Filter\EqualsFilter;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Purges lease UAT transactional and listing data while keeping NbLeasing catalog defaults.
 */
final class LeaseUatScenarioResetService
{
    /**
     * @param EntityRepository<NbLeaseCartLockCollection> $cartLockRepository
     * @param EntityRepository<NbLeaseBookingCollection> $bookingRepository
     * @param EntityRepository<OrderCollection> $orderRepository
     * @param EntityRepository<ProductCollection> $productRepository
     * @param EntityRepository<NbEstateDailyOccupancyCollection> $dailyOccupancyRepository
     * @param EntityRepository<NbEstateResourcePoolCollection> $resourcePoolRepository
     */
    public function __construct(
        private readonly EntityRepository $cartLockRepository,
        private readonly EntityRepository $bookingRepository,
        private readonly EntityRepository $orderRepository,
        private readonly EntityRepository $productRepository,
        private readonly EntityRepository $dailyOccupancyRepository,
        private readonly EntityRepository $resourcePoolRepository,
        private readonly LeaseUatProductNumberRangeResetter $productNumberRangeResetter,
    ) {
    }

    public function reset(Context $context, SymfonyStyle $io): void
    {
        $io->section('Reset lease UAT listing and transactional data');

        $io->listing([
            sprintf('Cart locks removed: %d', $this->deleteAllIds($this->cartLockRepository, $context)),
            sprintf('Lease bookings removed: %d', $this->deleteAllIds($this->bookingRepository, $context)),
            sprintf('Orders removed: %d', $this->deleteAllIds($this->orderRepository, $context)),
            sprintf('Daily occupancy rows removed: %d', $this->deleteAllIds($this->dailyOccupancyRepository, $context)),
            sprintf('Products removed: %d', $this->deleteLiveProducts($context)),
            sprintf('Estate resource pools removed: %d', $this->deleteAllIds($this->resourcePoolRepository, $context)),
            sprintf('Product number counters reset: %d', $this->productNumberRangeResetter->resetProductNumberCounters()),
        ]);
    }

    /**
     * @param EntityRepository<covariant \Shopware\Core\Framework\DataAbstractionLayer\EntityCollection<covariant \Shopware\Core\Framework\DataAbstractionLayer\Entity>> $repository
     */
    private function deleteAllIds(EntityRepository $repository, Context $context): int
    {
        $ids = $repository->searchIds(new Criteria(), $context)->getIds();
        if ($ids === []) {
            return 0;
        }

        $payload = [];
        foreach ($ids as $id) {
            if (!\is_string($id) || $id === '') {
                continue;
            }

            $payload[] = ['id' => $id];
        }

        foreach (array_chunk($payload, 50) as $chunk) {
            $repository->delete($chunk, $context);
        }

        return \count($payload);
    }

    private function deleteLiveProducts(Context $context): int
    {
        $criteria = new Criteria();
        $criteria->addFilter(new EqualsFilter('versionId', Defaults::LIVE_VERSION));

        $ids = $this->productRepository->searchIds($criteria, $context)->getIds();
        if ($ids === []) {
            return 0;
        }

        $payload = [];
        foreach ($ids as $id) {
            if (!\is_string($id) || $id === '') {
                continue;
            }

            $payload[] = [
                'id' => $id,
                'versionId' => Defaults::LIVE_VERSION,
            ];
        }

        foreach (array_chunk($payload, 50) as $chunk) {
            $this->productRepository->delete($chunk, $context);
        }

        return \count($payload);
    }
}
