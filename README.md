Bridge to use Symfony Messenger on AWS Lambda with [Bref](https://bref.sh).

This bridge allows messages to be dispatched to SQS, SNS or EventBridge, while workers handle those messages on AWS Lambda.

## Documentation

You can find the documentation [on the Bref website here](https://bref.sh/docs/symfony/messenger).

## Consuming SQS messages

The bundle registers the `Bref\Symfony\Messenger\Service\Sqs\SqsConsumer` service: it can be used as the handler of
a Lambda function without any configuration. The transport is found from the queue the messages come from.

Failed messages follow the configuration of Symfony Messenger:

- They are retried by the `retry_strategy` of the transport (3 times by default).
- They are then sent to the `failure_transport`, if there is one.
- Without a failure transport, the function reports the failure to SQS. SQS delivers the message again, until its
  `maxReceiveCount`, and then moves it to the dead letter queue.

SQS delays messages by 15 minutes at most: longer retry delays are shortened to 15 minutes.

An application that registers its own `SqsConsumer` service keeps the behavior below.

## Worker events

When an application registers its own consumer, messages are put on the bus by `SimpleBusDriver`, which does not
dispatch Symfony's worker events. Symfony implements retries, the failure transport and most
monitoring integrations as listeners on those events, so none of them run on Lambda
with that driver.

`EventDispatchingBusDriver` dispatches `WorkerMessageReceivedEvent`,
`WorkerMessageHandledEvent` and `WorkerMessageFailedEvent` like `messenger:consume`
does. Enable it by aliasing the `BusDriver` service:

```yaml
services:
    Bref\Symfony\Messenger\Service\BusDriver: '@Bref\Symfony\Messenger\Service\EventDispatchingBusDriver'
```
