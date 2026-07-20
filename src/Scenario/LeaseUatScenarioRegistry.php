<?php declare(strict_types=1);

namespace Nb\LeasingUatScenario\Scenario;

use Symfony\Component\Filesystem\Path;

final class LeaseUatScenarioRegistry
{
    private readonly string $scenariosDir;

    public function __construct(?string $pluginRoot = null)
    {
        $this->scenariosDir = Path::join($pluginRoot ?? \dirname(__DIR__, 2), 'src/Resources/fixtures/scenarios');
    }

    /**
     * @return list<LeaseUatScenarioDefinition>
     */
    public function all(): array
    {
        if (!is_dir($this->scenariosDir)) {
            return [];
        }

        $definitions = [];
        foreach (glob($this->scenariosDir . '/*.json') ?: [] as $path) {
            if (!\is_string($path)) {
                continue;
            }

            $definitions[] = $this->loadFile($path);
        }

        usort($definitions, static fn (LeaseUatScenarioDefinition $a, LeaseUatScenarioDefinition $b): int => strcmp($a->id, $b->id));

        return $definitions;
    }

    public function get(string $scenarioId): LeaseUatScenarioDefinition
    {
        $normalized = strtolower(trim($scenarioId));
        if (!str_starts_with($normalized, 'uat-lease-')) {
            throw new \InvalidArgumentException(sprintf(
                'Unknown lease UAT scenario "%s". Scenario ids must start with "uat-lease-". Run with --list to see available scenarios.',
                $scenarioId,
            ));
        }

        $path = Path::join($this->scenariosDir, $normalized . '.json');
        if (!is_readable($path)) {
            throw new \InvalidArgumentException(sprintf(
                'Unknown lease UAT scenario "%s". Expected manifest at %s. Run with --list to see available scenarios.',
                $scenarioId,
                $path,
            ));
        }

        return $this->loadFile($path);
    }

    private function loadFile(string $path): LeaseUatScenarioDefinition
    {
        /** @var array<string, mixed> $decoded */
        $decoded = json_decode((string) file_get_contents($path), true, 512, \JSON_THROW_ON_ERROR);

        $id = $this->requireString($decoded, 'id', $path);
        if (!str_starts_with($id, 'uat-lease-')) {
            throw new \RuntimeException(sprintf('Scenario manifest %s must use an id starting with "uat-lease-".', $path));
        }

        $mode = $this->parseMode($decoded, $path);

        return new LeaseUatScenarioDefinition(
            id: $id,
            leaseUatId: $this->requireString($decoded, 'leaseUatId', $path),
            title: $this->requireString($decoded, 'title', $path),
            mode: $mode,
            listingSlugs: $this->parseListingSlugs($decoded, $path, $mode),
        );
    }

    /**
     * @param array<string, mixed> $decoded
     */
    private function parseMode(array $decoded, string $path): LeaseUatScenarioMode
    {
        $value = $decoded['mode'] ?? null;
        if (!\is_string($value) || trim($value) === '') {
            throw new \RuntimeException(sprintf('Scenario manifest %s is missing non-empty "mode" (reset | reset-and-seed).', $path));
        }

        return LeaseUatScenarioMode::from(trim($value));
    }

    /**
     * @param array<string, mixed> $decoded
     *
     * @return list<string>
     */
    private function parseListingSlugs(array $decoded, string $path, LeaseUatScenarioMode $mode): array
    {
        if ($mode === LeaseUatScenarioMode::Reset) {
            if (\array_key_exists('listingSlug', $decoded) || \array_key_exists('listingSlugs', $decoded)) {
                throw new \RuntimeException(sprintf(
                    'Scenario manifest %s uses mode "reset" and must not include listing fixture slugs.',
                    $path,
                ));
            }

            return [];
        }

        $listingSlugs = [];
        if (isset($decoded['listingSlugs'])) {
            $raw = $decoded['listingSlugs'];
            if (!\is_array($raw) || $raw === []) {
                throw new \RuntimeException(sprintf(
                    'Scenario manifest %s must define a non-empty "listingSlugs" array.',
                    $path,
                ));
            }

            foreach ($raw as $index => $value) {
                if (!\is_string($value) || trim($value) === '') {
                    throw new \RuntimeException(sprintf(
                        'Scenario manifest %s listingSlugs[%d] must be a non-empty string.',
                        $path,
                        $index,
                    ));
                }

                $listingSlugs[] = trim($value);
            }
        } else {
            $value = $decoded['listingSlug'] ?? null;
            if (!\is_string($value) || trim($value) === '') {
                throw new \RuntimeException(sprintf(
                    'Scenario manifest %s uses mode "reset-and-seed" but is missing non-empty "listingSlug" or "listingSlugs".',
                    $path,
                ));
            }

            $listingSlugs[] = trim($value);
        }

        return $listingSlugs;
    }

    /**
     * @param array<string, mixed> $decoded
     */
    private function requireString(array $decoded, string $key, string $path): string
    {
        $value = $decoded[$key] ?? null;
        if (!\is_string($value) || trim($value) === '') {
            throw new \RuntimeException(sprintf('Scenario manifest %s is missing non-empty "%s".', $path, $key));
        }

        return trim($value);
    }
}
