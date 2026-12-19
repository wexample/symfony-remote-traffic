<?php

namespace Wexample\SymfonyRemoteTraffic\EventSubscriber;

use Symfony\Component\Console\ConsoleEvents;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpKernel\KernelEvents;
use Symfony\Component\Messenger\Event\WorkerMessageFailedEvent;
use Symfony\Component\Messenger\Event\WorkerMessageHandledEvent;
use Wexample\PhpRemote\Class\RemoteCall;
use Wexample\SymfonyRemoteTraffic\Service\TrafficRecorder;

/**
 * Hands each request the remotes report (php-remote's RemoteCall) to the
 * recorder, and has it write what waits once the work that made them is over:
 * a response sent, a command ended, a message a worker handled or failed on.
 */
class TrafficRecordSubscriber implements EventSubscriberInterface
{
    public function __construct(
        private readonly TrafficRecorder $recorder,
    ) {
    }

    public static function getSubscribedEvents(): array
    {
        return [
            RemoteCall::class => 'onCall',
            KernelEvents::TERMINATE => 'onOver',
            ConsoleEvents::TERMINATE => 'onOver',
            WorkerMessageHandledEvent::class => 'onOver',
            WorkerMessageFailedEvent::class => 'onOver',
        ];
    }

    public function onCall(RemoteCall $call): void
    {
        $this->recorder->record($call);
    }

    public function onOver(): void
    {
        $this->recorder->flush();
    }
}
