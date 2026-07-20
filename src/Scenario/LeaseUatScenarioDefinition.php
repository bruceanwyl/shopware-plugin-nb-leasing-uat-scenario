<?php declare(strict_types=1);

namespace Nb\LeasingUatScenario\Scenario;

final readonly class LeaseUatScenarioDefinition
{
    /**
     * @param list<string> $listingSlugs NbLeasingDemoData lease fixture slugs
     */
    public function __construct(
        public string $id,
        public string $leaseUatId,
        public string $title,
        public LeaseUatScenarioMode $mode,
        public array $listingSlugs,
    ) {
    }
}
