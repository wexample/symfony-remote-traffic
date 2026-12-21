<?php

namespace Wexample\SymfonyRemoteTraffic\Command;

use DateTimeImmutable;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Wexample\PhpFile\Helper\FileSizeHelper;
use Wexample\SymfonyRemoteTraffic\Class\TrafficSummary;
use Wexample\SymfonyRemoteTraffic\Entity\TrafficCall;
use Wexample\SymfonyRemoteTraffic\Repository\TrafficCallRepository;

/**
 * The traffic read from a terminal: what each remote was asked over the last
 * hours, and its latest requests one by one with what an error answered.
 */
#[AsCommand(name: 'remote-traffic:show', description: 'Show what the remotes were asked: a sum per remote and host, and the latest requests.')]
class TrafficShowCommand extends Command
{
    public function __construct(
        private readonly TrafficCallRepository $calls,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addOption('hours', null, InputOption::VALUE_REQUIRED, 'The hours summed up.', 24)
            ->addOption('last', null, InputOption::VALUE_REQUIRED, 'The latest requests listed one by one; 0 for none.', 10)
            ->addOption('remote', null, InputOption::VALUE_REQUIRED, 'List the requests of this remote only.')
            ->addOption('failed', null, InputOption::VALUE_NONE, 'List the requests that failed only.');
    }

    protected function execute(
        InputInterface $input,
        OutputInterface $output
    ): int {
        $io = new SymfonyStyle($input, $output);
        $hours = (int) $input->getOption('hours');

        $io->section(sprintf('The last %d hours', $hours));
        $io->table(
            ['Remote', 'Host', 'Requests', 'Failed', 'Average (ms)', 'Longest (ms)', 'Received', 'Last (UTC)'],
            array_map(static fn (TrafficSummary $summary): array => [
                $summary->remoteKey ?? '—',
                $summary->host,
                $summary->calls,
                0 === $summary->failures ? '0' : sprintf('%d (%d %%)', $summary->failures, round(100 * $summary->getFailureRate())),
                $summary->averageDurationMs,
                $summary->maxDurationMs,
                FileSizeHelper::format($summary->receivedBytes),
                $summary->lastCallAt->format('Y-m-d H:i:s'),
            ], $this->calls->summarize(new DateTimeImmutable(sprintf('-%d hours', $hours))))
        );

        $last = (int) $input->getOption('last');

        if ($last > 0) {
            $io->section('The latest requests');
            $io->table(
                ['Started (UTC)', 'Remote', 'Request', 'Status', 'ms', 'What went wrong'],
                array_map(static fn (TrafficCall $call): array => [
                    $call->getStartedAt()->format('Y-m-d H:i:s'),
                    $call->getRemoteKey() ?? '—',
                    $call->getMethod().' '.mb_strimwidth($call->getUrl(), 0, 80, '…'),
                    match ($call->getStatusCode()) {
                        // What has no status to answer says how it ended.
                        null => $call->isFailed() ? 'failed' : 'done',
                        0 => '—',
                        default => $call->getStatusCode(),
                    },
                    $call->getDurationMs(),
                    mb_strimwidth(trim((string) preg_replace('/\s+/', ' ', $call->getError().' '.$call->getExcerpt())), 0, 120, '…'),
                ], $this->calls->findRecent($last, $input->getOption('remote'), $input->getOption('failed')))
            );
        }

        return Command::SUCCESS;
    }
}
