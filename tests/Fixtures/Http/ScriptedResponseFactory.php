<?php

declare(strict_types=1);

namespace Wexample\SymfonyRemoteTraffic\Tests\Fixtures\Http;

use Symfony\Component\HttpClient\Response\MockResponse;
use Symfony\Contracts\HttpClient\ResponseInterface;

/**
 * What the fixture app's HttpClient answers: the responses a test queued, in
 * order, then `ok`.
 */
final class ScriptedResponseFactory
{
    /** @var list<MockResponse> */
    public array $responses = [];

    public function __invoke(): ResponseInterface
    {
        return array_shift($this->responses) ?? new MockResponse('ok');
    }
}
