<?php declare(strict_types=1);

namespace Bref\Symfony\Messenger\Service;

use Psr\Container\ContainerInterface;
use Psr\EventDispatcher\EventDispatcherInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\Event\WorkerMessageFailedEvent;
use Symfony\Component\Messenger\Event\WorkerMessageHandledEvent;
use Symfony\Component\Messenger\Event\WorkerMessageReceivedEvent;
use Symfony\Component\Messenger\Exception\HandlerFailedException;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Messenger\Stamp\ConsumedByWorkerStamp;
use Symfony\Component\Messenger\Stamp\ReceivedStamp;
use Throwable;

/**
 * A bus driver that dispatches the same worker events as Symfony's
 * `messenger:consume` worker.
 *
 * Symfony builds retries, the failure transport and most monitoring
 * integrations on top of these events, so they only work when something
 * dispatches them. Use this driver instead of the SimpleBusDriver to get
 * that behaviour on Lambda.
 */
final class EventDispatchingBusDriver implements BusDriver
{
    /** @var LoggerInterface */
    private $logger;
    /** @var EventDispatcherInterface */
    private $eventDispatcher;
    /** @var ContainerInterface|null */
    private $failureTransports;

    /**
     * @param ContainerInterface|null $failureTransports The failure transports, indexed by the name of the transports that use them.
     */
    public function __construct(LoggerInterface $logger, EventDispatcherInterface $eventDispatcher, ?ContainerInterface $failureTransports = null)
    {
        $this->logger = $logger;
        $this->eventDispatcher = $eventDispatcher;
        $this->failureTransports = $failureTransports;
    }

    /**
     * @throws Throwable When the message failed, and Symfony neither retries it nor sends it to a failure transport.
     */
    public function putEnvelopeOnBus(MessageBusInterface $bus, Envelope $envelope, string $transportName): ?Envelope
    {
        $receivedEvent = new WorkerMessageReceivedEvent($envelope, $transportName);
        $this->eventDispatcher->dispatch($receivedEvent);
        $envelope = $receivedEvent->getEnvelope();

        if (! $receivedEvent->shouldHandle()) {
            return null;
        }

        try {
            $envelope = $bus->dispatch($envelope->with(new ReceivedStamp($transportName), new ConsumedByWorkerStamp));
        } catch (Throwable $e) {
            // Knows which handlers succeeded: a retry does not run them again
            if ($e instanceof HandlerFailedException) {
                $envelope = $e->getEnvelope();
            }

            $failedEvent = new WorkerMessageFailedEvent($envelope, $transportName, $e);
            $this->eventDispatcher->dispatch($failedEvent);

            // Symfony sent the message again, to this transport or to the failure transport: this one is done.
            // Throwing would make AWS deliver it a second time.
            if ($failedEvent->willRetry() || ($this->failureTransports && $this->failureTransports->has($transportName))) {
                return $failedEvent->getEnvelope();
            }

            while ($e instanceof HandlerFailedException) {
                $previous = $e->getPrevious();
                if (! $previous) {
                    break;
                }
                $e = $previous;
            }

            throw $e;
        }

        $this->eventDispatcher->dispatch(new WorkerMessageHandledEvent($envelope, $transportName));

        $message = $envelope->getMessage();
        $this->logger->info('{class} was handled successfully.', [
            'class' => get_class($message),
            'message' => $message,
            'transport' => $transportName,
        ]);

        return $envelope;
    }
}
