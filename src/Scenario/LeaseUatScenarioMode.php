<?php declare(strict_types=1);

namespace Nb\LeasingUatScenario\Scenario;

enum LeaseUatScenarioMode: string
{
    case Reset = 'reset';
    case ResetAndSeed = 'reset-and-seed';
}
