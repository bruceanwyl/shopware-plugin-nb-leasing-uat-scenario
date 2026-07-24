<?php declare(strict_types=1);

namespace Nb\LeasingUatScenario\Tests\Unit\Scenario;

use Nb\LeasingUatScenario\Scenario\LeaseUatScenarioMode;
use Nb\LeasingUatScenario\Scenario\LeaseUatScenarioRegistry;
use PHPUnit\Framework\TestCase;

final class LeaseUatScenarioRegistryTest extends TestCase
{
    private LeaseUatScenarioRegistry $registry;

    protected function setUp(): void
    {
        $this->registry = new LeaseUatScenarioRegistry(\dirname(__DIR__, 3));
    }

    public function testHbr001ManifestIsResetOnly(): void
    {
        $definition = $this->registry->get('uat-lease-hbr-001');

        self::assertSame('uat-lease-hbr-001', $definition->id);
        self::assertSame('LeaseUat-HBR-001', $definition->leaseUatId);
        self::assertSame(LeaseUatScenarioMode::Reset, $definition->mode);
        self::assertSame([], $definition->listingSlugs);
    }

    public function testHbr002ManifestSeedsBaselineAndCompanionFixtures(): void
    {
        $definition = $this->registry->get('uat-lease-hbr-002');

        self::assertSame('LeaseUat-HBR-002', $definition->leaseUatId);
        self::assertSame(['uat-lease-003', 'uat-lease-002'], $definition->listingSlugs);
    }

    public function testHbrScenarioListingSlugs(): void
    {
        self::assertSame(['uat-lease-003'], $this->registry->get('uat-lease-hbr-003')->listingSlugs);
        self::assertSame(['uat-lease-006'], $this->registry->get('uat-lease-hbr-004')->listingSlugs);
        self::assertSame(['uat-lease-013'], $this->registry->get('uat-lease-hbr-005')->listingSlugs);
        self::assertSame(['uat-lease-010'], $this->registry->get('uat-lease-hbr-006')->listingSlugs);
        self::assertSame(['uat-lease-010b'], $this->registry->get('uat-lease-hbr-007a')->listingSlugs);
        self::assertSame(['uat-lease-010c'], $this->registry->get('uat-lease-hbr-007b')->listingSlugs);
    }

    public function testLegacyCatalogueScenariosStillLoad(): void
    {
        self::assertSame(['uat-lease-003'], $this->registry->get('uat-lease-004')->listingSlugs);
        self::assertSame(['uat-lease-003'], $this->registry->get('uat-lease-005')->listingSlugs);
        self::assertSame(['uat-lease-012'], $this->registry->get('uat-lease-012')->listingSlugs);
    }

    public function testRejectsNonLeaseScenarioId(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->registry->get('uat-hire-001');
    }
}
