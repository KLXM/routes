<?php

namespace Klxm\Routes\Console;

use Klxm\Routes\Routes;
use Klxm\Routes\Sources;
use Redaxo\Core\Console\AbstractCommand;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Attribute\Option;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Style\SymfonyStyle;

use function count;
use function sprintf;

/** @internal */
#[AsCommand(name: 'routes:rebuild', description: 'Rebuilds the addresses of pages and sources (including the cache)')]
final class RoutesRebuildCommand extends AbstractCommand
{
    public function __invoke(SymfonyStyle $io, #[Option(description: 'Only this source (key)')] string $source = ''): int
    {
        if ('' !== $source) {
            if (null === Sources::get($source)) {
                $io->error(sprintf('Source "%s" does not exist. Available: %s', $source, implode(', ', array_keys(Sources::all())) ?: '–'));

                return Command::FAILURE;
            }
            $io->success(sprintf('%s: %d addresses.', $source, Routes::rebuildSource($source)));

            return Command::SUCCESS;
        }
        Routes::rebuild(true);
        $rows = [];
        foreach (Sources::all() as $key => $s) {
            $rows[] = [$key, $s->label(), count(iterator_to_array(Routes::entries($key), false))];
        }
        if ($rows) {
            $io->table(['Source', 'Name', 'Addresses'], $rows);
        }
        $io->success(sprintf('%d pages rebuilt.', count(Routes::all())));

        return Command::SUCCESS;
    }
}
