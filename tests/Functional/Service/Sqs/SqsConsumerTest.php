<?php declare(strict_types=1);

namespace Bref\Symfony\Messenger\Test\Functional\Service\Sqs;

use Bref\Context\Context;
use Bref\Symfony\Messenger\Service\Sqs\SqsConsumer;
use Bref\Symfony\Messenger\Test\Functional\BaseFunctionalTest;
use Bref\Symfony\Messenger\Test\Resources\TestMessage\TestMessage;
use Nyholm\BundleTest\TestKernel;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\Transport\Serialization\PhpSerializer;
use Symfony\Component\Messenger\Transport\TransportInterface;

class SqsConsumerTest extends BaseFunctionalTest
{
    public function test_failed_messages_go_to_the_failure_transport_without_service_configuration(): void
    {
        self::bootKernel([
            'config' => static function (TestKernel $kernel) {
                $kernel->addTestConfig(dirname(__DIR__, 3) . '/Resources/config/sqs_failure_transport.yaml');
            },
        ]);

        // Not `self::getContainer()`, which can access private services: on Lambda, the service is the handler of the function
        $consumer = self::$kernel->getContainer()->get(SqsConsumer::class);
        $this->assertInstanceOf(SqsConsumer::class, $consumer);

        $message = (new PhpSerializer)->encode(new Envelope(new TestMessage('hello')));
        $result = $consumer->handle([
            'Records' => [
                [
                    'eventSource' => 'aws:sqs',
                    'messageId' => 'e00c848c-2579-4f6a-a006-ccdc2808ed64',
                    'body' => $message['body'],
                    'messageAttributes' => [],
                    'eventSourceARN' => 'arn:aws:sqs:us-east-1:1234567890:bref-test',
                ],
            ],
        ], new Context('', 0, '', ''));

        // Nothing for SQS to deliver again
        $this->assertNull($result);
        $transport = self::getContainer()->get('messenger.transport.failed');
        $this->assertInstanceOf(TransportInterface::class, $transport);
        $failedMessages = [...$transport->get()];
        $this->assertCount(1, $failedMessages);
        $this->assertEquals(new TestMessage('hello'), $failedMessages[0]->getMessage());
    }
}
