<?php

namespace Wexample\SymfonyRemoteTraffic\Command;

use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\Scheduler\Attribute\AsPeriodicTask;
use Wexample\SymfonyRemoteTraffic\Service\TrafficPurgeService;

/**
 * The retention applied, once a day on the Scheduler — or by hand.
 */
#[AsCommand(name: 'remote-traffic:purge', description: 'Delete the requests to the remotes made longer ago than the retention.')]
#[AsPeriodicTask('1 day', from: '03:25')]
class TrafficPurgeCommand extends Command
{
    public function __construct(
        private readonly TrafficPurgeService $purgeService,
    ) {
        parent::__construct();
    }

    protected function execute(
        InputInterface $input,
        OutputInterface $output
    ): int {
        $io = new SymfonyStyle($input, $output);
        $purged = $this->purgeService->purge();

        if (null === $purged) {
            $io->note('No retention: every request is kept.');

            return Command::SUCCESS;
        }

        $io->writeln(sprintf('%d requests deleted.', $purged));

        return Command::SUCCESS;
    }
}
