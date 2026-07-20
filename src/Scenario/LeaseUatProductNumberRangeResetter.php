<?php declare(strict_types=1);

namespace Nb\LeasingUatScenario\Scenario;

use Doctrine\DBAL\Connection;

/**
 * Clears Shopware product number-range state so the next reservation uses the configured start value.
 */
final class LeaseUatProductNumberRangeResetter
{
    public function __construct(
        private readonly Connection $connection,
    ) {
    }

    public function resetProductNumberCounters(): int
    {
        $rangeIds = $this->connection->fetchFirstColumn('
            SELECT nr.id
            FROM number_range nr
            INNER JOIN number_range_type nrt ON nrt.id = nr.type_id
            WHERE nrt.technical_name = :typeName
        ', ['typeName' => 'product']);

        if ($rangeIds === []) {
            return 0;
        }

        $deleted = 0;
        foreach ($rangeIds as $rangeId) {
            if (!\is_string($rangeId) || $rangeId === '') {
                continue;
            }

            $deleted += $this->connection->executeStatement(
                'DELETE FROM number_range_state WHERE number_range_id = :rangeId',
                ['rangeId' => $rangeId],
            );
        }

        return $deleted;
    }
}
