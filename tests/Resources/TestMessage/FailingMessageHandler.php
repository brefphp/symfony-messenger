<?php declare(strict_types=1);

namespace Bref\Symfony\Messenger\Test\Resources\TestMessage;

use Symfony\Component\Messenger\Exception\UnrecoverableMessageHandlingException;

final class FailingMessageHandler
{
    public function __invoke(TestMessage $message): void
    {
        // Not retried: goes directly to the failure transport
        throw new UnrecoverableMessageHandlingException('boom');
    }
}
