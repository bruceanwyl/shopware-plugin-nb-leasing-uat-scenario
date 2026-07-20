<?php declare(strict_types=1);

namespace Nb\LeasingUatScenario\Command;

use Nb\LeasingUatScenario\Scenario\LeaseUatScenarioRegistry;
use Nb\LeasingUatScenario\Scenario\LeaseUatScenarioRunner;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(
    name: 'nb:leasing:uat-scenario:run',
    description: 'Reset or reset-and-seed a curated lease UAT scenario (dev/UAT only).',
)]
final class RunLeaseUatScenarioCommand extends Command
{
    public function __construct(
        private readonly LeaseUatScenarioRegistry $scenarioRegistry,
        private readonly LeaseUatScenarioRunner $scenarioRunner,
        private readonly string $kernelEnvironment,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addArgument('scenario', InputArgument::OPTIONAL, 'Scenario id, e.g. uat-lease-hbr-001')
            ->addOption('list', null, InputOption::VALUE_NONE, 'List available scenarios')
            ->addOption('force', null, InputOption::VALUE_NONE, 'Allow running when APP_ENV=prod');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);

        if ($input->getOption('list')) {
            $this->listScenarios($io);

            return Command::SUCCESS;
        }

        if ($this->kernelEnvironment === 'prod' && !$input->getOption('force')) {
            $io->error('Refusing to run lease UAT scenarios in prod. Use --force if you really mean it.');

            return Command::FAILURE;
        }

        $scenarioId = $input->getArgument('scenario');
        if (!\is_string($scenarioId) || trim($scenarioId) === '') {
            $io->error('Missing scenario id. Example: php bin/console nb:leasing:uat-scenario:run uat-lease-hbr-001');
            $this->listScenarios($io);

            return Command::FAILURE;
        }

        try {
            $this->scenarioRunner->run(trim($scenarioId), $io);
        } catch (\InvalidArgumentException $exception) {
            $io->error($exception->getMessage());
            $this->listScenarios($io);

            return Command::FAILURE;
        }

        return Command::SUCCESS;
    }

    private function listScenarios(SymfonyStyle $io): void
    {
        $definitions = $this->scenarioRegistry->all();
        if ($definitions === []) {
            $io->warning('No scenario manifests found under src/Resources/fixtures/scenarios/.');

            return;
        }

        $rows = [];
        foreach ($definitions as $definition) {
            $listingLabel = $definition->listingSlugs === []
                ? '—'
                : implode(', ', $definition->listingSlugs);
            $rows[] = [
                $definition->id,
                $definition->leaseUatId,
                $definition->mode->value,
                $listingLabel,
                $definition->title,
            ];
        }

        $io->section('Available lease UAT scenarios');
        $io->table(['Scenario', 'LeaseUat case', 'Mode', 'Fixture slug(s)', 'Title'], $rows);
    }
}
