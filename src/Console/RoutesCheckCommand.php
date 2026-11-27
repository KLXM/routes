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

#[AsCommand(name: 'routes:check', description: 'Prüft Adressen, SEO und GEO (Titel, Beschreibungen, Canonical, Weiterleitungen, Domains, Quellen)')]
final class RoutesCheckCommand extends AbstractCommand
{
    public function __invoke(SymfonyStyle $io): int
    {
        $rows = Check::run();
        if ([] === $rows) {
            $io->success('Keine Auffälligkeiten.');

            return 0;
        }
        $io->table(['Stufe', 'Bereich', 'Befund', 'Adresse'], array_map(static fn (array $r): array => [['error' => 'Fehler', 'warn' => 'Warnung', 'info' => 'Hinweis'][$r['level']], $r['area'], $r['text'], $r['url']], $rows));
        $n = array_count_values(array_column($rows, 'level'));
        $io->writeln(($n['error'] ?? 0) . ' Fehler, ' . ($n['warn'] ?? 0) . ' Warnungen, ' . ($n['info'] ?? 0) . ' Hinweise (' . count($rows) . ')');

        return isset($n['error']) ? 1 : 0;
    }
}
