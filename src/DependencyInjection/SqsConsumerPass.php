<?php declare(strict_types=1);

namespace Bref\Symfony\Messenger\DependencyInjection;

use Bref\Symfony\Messenger\Service\EventDispatchingBusDriver;
use Bref\Symfony\Messenger\Service\Sqs\SqsConsumer;
use Bref\Symfony\Messenger\Service\Sqs\SqsTransportNameResolver;
use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Reference;

/**
 * Registers a `SqsConsumer` that needs no configuration, unless the application registers its own.
 */
final class SqsConsumerPass implements CompilerPassInterface
{
    private const FAILURE_LISTENER = 'messenger.failure.send_failed_message_to_failure_transport_listener';

    public function process(ContainerBuilder $container): void
    {
        // Symfony removes the listener when there are no failure transports
        if ($container->hasDefinition(self::FAILURE_LISTENER) && $container->hasDefinition(EventDispatchingBusDriver::class)) {
            $container->getDefinition(EventDispatchingBusDriver::class)
                ->setArgument('$failureTransports', $container->getDefinition(self::FAILURE_LISTENER)->getArgument(0));
        }

        // Messenger can be disabled in the configuration
        if ($container->has(SqsConsumer::class) || ! $container->has('messenger.routable_message_bus')) {
            return;
        }

        $container->register(SqsConsumer::class, SqsConsumer::class)
            // Fetched from the container as the handler of the Lambda function
            ->setPublic(true)
            ->setArguments([
                '$busDriver' => new Reference(EventDispatchingBusDriver::class),
                '$bus' => new Reference('messenger.routable_message_bus'),
                '$serializer' => new Reference('messenger.default_serializer'),
                '$logger' => new Reference('logger', ContainerBuilder::NULL_ON_INVALID_REFERENCE),
                '$partialBatchFailure' => true,
                '$transportNameResolver' => new Reference(SqsTransportNameResolver::class),
            ]);
    }
}
