# Change Log

The change log describes what is "Added", "Removed", "Changed" or "Fixed" between each release.

## Unreleased

Added `EventDispatchingBusDriver`, an opt-in `BusDriver` that dispatches the same
`WorkerMessageReceivedEvent`, `WorkerMessageHandledEvent` and `WorkerMessageFailedEvent`
as Symfony's `messenger:consume` worker. This makes retries, the failure transport and
event-based monitoring integrations work when consuming messages on Lambda.
The default driver is unchanged.

Added a default `SqsConsumer` service, with `EventDispatchingBusDriver` and partial batch failures.
Applications that register their own `SqsConsumer` keep it.

Fixed the detection of SQS and SNS transports with Symfony 8.2 when Messenger is configured with
`messenger:` at the root instead of `framework: messenger:`.

Fixed: `SnsTransport` now writes the message headers the way `SqsConsumer` and Symfony's Amazon SQS transport read them, so a queue subscribed to an SNS topic can be consumed again. The aggregated `Headers` attribute `SnsConsumer` reads is published unchanged.

## 0.4.2

Added support for [EventBusName](https://docs.aws.amazon.com/eventbridge/latest/APIReference/API_PutEventsRequestEntry.html#eventbridge-Type-PutEventsRequestEntry-EventBusName) with EventBridgeTransport
## 0.4.0

Use the SQS transport provided by [Symfony Amazon SQS Messenger](https://symfony.com/doc/current/messenger.html#amazon-sqs).
See [UPGRADE-0.4.md](UPGRADE-0.4.md)
## 0.1.0

First release