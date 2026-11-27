<?php

namespace Klxm\Routes\Console;

use Klxm\Routes\Check;
use Redaxo\Core\Console\AbstractCommand;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Style\SymfonyStyle;

use function array_column;
use function array_count_values;
use function array_map;
use function count;

#[AsCommand(name: 'routes:check', description: 'Checks addresses, SEO and GEO (titles, descriptions, canonical, redirects, domains, sources)')]
final class RoutesCheckCommand extends AbstractCommand
{
    public function __invoke(SymfonyStyle $io): int
    {
        $rows = Check::run();
        if ([] === $rows) {
            $io->success('Nothing to report.');

            return 0;
        }
        $io->table(['Level', 'Area', 'Finding', 'Address'], array_map(static fn (array $r): array => [$r['level'], $r['area'], $r['text'], $r['url']], $rows));
        $n = array_count_values(array_column($rows, 'level'));
        $io->writeln(($n['error'] ?? 0) . ' errors, ' . ($n['warn'] ?? 0) . ' warnings, ' . ($n['info'] ?? 0) . ' hints (' . count($rows) . ')');

        return isset($n['error']) ? 1 : 0;
    }
}
