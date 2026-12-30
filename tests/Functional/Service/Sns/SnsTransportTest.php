<?php declare(strict_types=1);

namespace Bref\Symfony\Messenger\Test\Functional\Service\Sns;

use AsyncAws\Core\Test\ResultMockFactory;
use AsyncAws\Sns\Result\PublishResponse;
use AsyncAws\Sns\ValueObject\MessageAttributeValue;
use AsyncAws\Sns\SnsClient;
use Bref\Context\Context;
use Bref\Symfony\Messenger\Service\BusDriver;
use Bref\Symfony\Messenger\Service\Sns\SnsFifoStamp;
use Bref\Symfony\Messenger\Service\Sns\SnsTransport;
use Bref\Symfony\Messenger\Service\Sns\SnsTransportFactory;
use Bref\Symfony\Messenger\Service\Sqs\SqsConsumer;
use Bref\Symfony\Messenger\Test\Functional\BaseFunctionalTest;
use Bref\Symfony\Messenger\Test\Resources\TestMessage\TestMessage;
use Nyholm\BundleTest\TestKernel;
use Symfony\Component\Messenger\Envelope;
use Symfony\Component\Messenger\MessageBusInterface;
use Symfony\Component\Messenger\Transport\Serialization\PhpSerializer;
use Symfony\Component\Messenger\Transport\Serialization\SerializerInterface;

class SnsTransportTest extends BaseFunctionalTest
{
    protected function setUp(): void
    {
        parent::setUp();

        self::bootKernel([
            'config' => static function (TestKernel $kernel) {
                $kernel->addTestConfig(dirname(__DIR__, 3).'/Resources/config/sns.yaml');
            },
        ]);
    }

    public function test factory(): void
    {
        /** @var SnsTransportFactory $factory */
        $factory = self::getContainer()->get(SnsTransportFactory::class);
        $this->assertInstanceOf(SnsTransportFactory::class, $factory);

        $this->assertTrue($factory->supports('sns://arn:aws:sns:us-east-1:1234567890:test', []));
        $this->assertFalse($factory->supports('https://example.com', []));
        $this->assertFalse($factory->supports('arn:aws:sns:us-east-1:1234567890:test', []));

        $transport = $factory->createTransport('sns://arn:aws:sns:us-east-1:1234567890:test', [], new PhpSerializer);
        $this->assertInstanceOf(SnsTransport::class, $transport);
    }

    public function test send message(): void
    {
        $sns = $this->getMockBuilder(SnsClient::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['publish'])
            ->getMock();
        $sns->expects($this->once())
            ->method('publish')
            ->with($this->callback(function ($input) {
                $this->assertEquals('arn:aws:sns:us-east-1:1234567890:test', $input['TopicArn']);

                return true;
            }))
            ->willReturn(ResultMockFactory::create(PublishResponse::class, ['MessageId' => 4711]));
        self::getContainer()->set('bref.messenger.sns_client', $sns);

        /** @var MessageBusInterface $bus */
        $bus = self::getContainer()->get(MessageBusInterface::class);
        $bus->dispatch(new TestMessage('hello'));
    }

    public function testRejectsMessageWhenQueueIsFifoWithoutStamp()
    {
        $snsClient = $this->getMockBuilder(SnsClient::class)->disableOriginalConstructor()->getMock();
        $serializer = self::getContainer()->get(SerializerInterface::class);
        $snsTransport = new SnsTransport($snsClient, $serializer, "arn:aws:sns:us-east-1:1234567890:test.fifo'"); // fifo suffix designates fifo queue
        $msg = new TestMessage("hello");
        $envelope = new Envelope($msg);
        $this->expectExceptionMessage("SnsFifoStamp required for fifo topic");
        $snsTransport->send($envelope);
    }
    public function testAcceptsMessageWhenQueueIsFifoWithStamp(){
        $snsClient = $this->getMockBuilder(SnsClient::class)->disableOriginalConstructor()->getMock();
        $snsClient->expects($this->once())->method("publish")->willReturn(ResultMockFactory::create(PublishResponse::class, ['MessageId' => 4711]));
        $serializer = self::getContainer()->get(SerializerInterface::class);
        $snsTransport = new SnsTransport($snsClient, $serializer, "arn:aws:sns:us-east-1:1234567890:test.fifo'"); // fifo suffix designates fifo queue
        $msg = new TestMessage("hello");
        $envelope = new Envelope($msg, [new SnsFifoStamp("123","456")]);
        $resp = $snsTransport->send($envelope);
        $this->assertInstanceOf(Envelope::class, $resp);
    }
    public function testAttachingSnsFifoStampToMessageAppliesMessageGroupId(){
        $snsClient = $this->getMockBuilder(SnsClient::class)->disableOriginalConstructor()->getMock();
        $snsClient->expects($this->once())->method("publish")
            ->with($this->callback(function($params){
                $this->assertEquals("123", $params["MessageGroupId"]);
                return true;
            }))
            ->willReturn(ResultMockFactory::create(PublishResponse::class, ['MessageId' => 4711]));
        $serializer = self::getContainer()->get(SerializerInterface::class);
        $snsTransport = new SnsTransport($snsClient, $serializer, "arn:aws:sns:us-east-1:1234567890:test.fifo'"); // fifo suffix designates fifo queue
        $msg = new TestMessage("hello");
        $envelope = new Envelope($msg, [new SnsFifoStamp("123","456")]);
        $resp = $snsTransport->send($envelope);
        $this->assertInstanceOf(Envelope::class, $resp);
    }
    public function testAttachingSnsFifoStampToMessageAppliesMessageDeDeuplicatId(){
        $snsClient = $this->getMockBuilder(SnsClient::class)->disableOriginalConstructor()->getMock();
        $snsClient->expects($this->once())->method("publish")
            ->with($this->callback(function($params){
                $this->assertEquals("456", $params["MessageDeduplicationId"]);
                return true;
            }))
            ->willReturn(ResultMockFactory::create(PublishResponse::class, ['MessageId' => 4711]));
        $serializer = self::getContainer()->get(SerializerInterface::class);
        $snsTransport = new SnsTransport($snsClient, $serializer, "arn:aws:sns:us-east-1:1234567890:test.fifo'"); // fifo suffix designates fifo queue
        $msg = new TestMessage("hello");
        $envelope = new Envelope($msg, [new SnsFifoStamp("123","456")]);
        $resp = $snsTransport->send($envelope);
        $this->assertInstanceOf(Envelope::class, $resp);
    }
    public function testAttachingSnsFifoStampToMessageAllowsNullMessageGroupId(){
        //  in fifo queues message group id can be null when the de-dupe scope is the entire queue.
        $snsClient = $this->getMockBuilder(SnsClient::class)->disableOriginalConstructor()->getMock();
        $snsClient->expects($this->once())->method("publish")
            ->willReturn(ResultMockFactory::create(PublishResponse::class, ['MessageId' => 4711]));
        $serializer = self::getContainer()->get(SerializerInterface::class);
        $snsTransport = new SnsTransport($snsClient, $serializer, "arn:aws:sns:us-east-1:1234567890:test.fifo'"); // fifo suffix designates fifo queue
        $msg = new TestMessage("hello");
        $envelope = new Envelope($msg, [new SnsFifoStamp(null,"456")]);
        $resp = $snsTransport->send($envelope);
        $this->assertInstanceOf(Envelope::class, $resp);
    }

    public function testPublishesHeadersAsIndividualMessageAttributes(): void
    {
        $attributes = $this->publishWithHeaders([
            'type' => TestMessage::class,
            'Content-Type' => 'application/json',
        ]);

        $this->assertSame(TestMessage::class, $attributes['type']->getStringValue());
        $this->assertSame('String', $attributes['type']->getDataType());
        $this->assertSame('application/json', $attributes['Content-Type']->getStringValue());
        $this->assertArrayNotHasKey('X-Symfony-Messenger', $attributes);
    }

    public function testKeepsPublishingTheAggregatedHeadersAttribute(): void
    {
        $headers = ['type' => TestMessage::class];

        $attributes = $this->publishWithHeaders($headers);

        $this->assertSame(json_encode($headers), $attributes['Headers']->getStringValue());
    }

    public function testAggregatesHeadersThatCannotBeAMessageAttribute(): void
    {
        $stampHeader = 'X-Message-Stamp-Symfony\\Component\\Messenger\\Stamp\\DelayStamp';

        $attributes = $this->publishWithHeaders([
            'type' => TestMessage::class,
            $stampHeader => '[{"delay":1000}]',
            'empty' => '',
        ]);

        $this->assertArrayNotHasKey($stampHeader, $attributes);
        $this->assertArrayNotHasKey('empty', $attributes);
        $this->assertSame(
            json_encode([$stampHeader => '[{"delay":1000}]', 'empty' => '']),
            $attributes['X-Symfony-Messenger']->getStringValue()
        );
    }

    public function testAggregatesHeadersWithAnAwsReservedPrefixWhateverTheirCase(): void
    {
        $reservedHeaders = ['AWS.foo' => 'a', 'aws.foo' => 'b', 'Amazon.foo' => 'c', 'amazon.foo' => 'd'];

        $attributes = $this->publishWithHeaders($reservedHeaders);

        $this->assertSame(['Headers', 'X-Symfony-Messenger'], array_keys($attributes));
        $this->assertSame(json_encode($reservedHeaders), $attributes['X-Symfony-Messenger']->getStringValue());
    }

    public function testAggregatesHeadersWithAValueThatSnsRejects(): void
    {
        $headers = ['empty' => '', 'control' => "a\x1Fb", 'emoji' => '😀', 'array' => ['tenant' => 1]];

        $attributes = $this->publishWithHeaders($headers);

        $this->assertSame(['Headers', 'X-Symfony-Messenger'], array_keys($attributes));
        $this->assertSame($headers, json_decode($attributes['X-Symfony-Messenger']->getStringValue(), true));
    }

    public function testHeadersSurviveTheRoundTripThroughAnSqsSubscriber(): void
    {
        $headers = [
            'type' => TestMessage::class,
            'Content-Type' => 'application/json',
            'X-Message-Stamp-Symfony\\Component\\Messenger\\Stamp\\DelayStamp' => '[{"delay":1000}]',
        ];

        $receivedHeaders = $this->consumeFromSqs($this->publishWithHeaders($headers));

        // The attribute SnsConsumer reads is received as one more header.
        unset($receivedHeaders['Headers']);
        // The aggregated headers come back first, so the order differs from the one that was published.
        $this->assertEquals($headers, $receivedHeaders);
    }

    /**
     * @param array<string, string> $headers
     *
     * @return array<string, MessageAttributeValue>
     */
    private function publishWithHeaders(array $headers): array
    {
        $published = [];

        $sns = $this->getMockBuilder(SnsClient::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['publish'])
            ->getMock();
        $sns->expects($this->once())
            ->method('publish')
            ->with($this->callback(function ($input) use (&$published) {
                $published = $input['MessageAttributes'];

                return true;
            }))
            ->willReturn(ResultMockFactory::create(PublishResponse::class, ['MessageId' => 4711]));

        $transport = new SnsTransport(
            $sns,
            new HeaderSerializerStub($headers),
            'arn:aws:sns:us-east-1:1234567890:test'
        );
        $transport->send(new Envelope(new TestMessage('hello')));

        return $published;
    }

    /**
     * Passes the attributes to SqsConsumer, like a queue subscribed to the topic with raw message delivery.
     *
     * @param array<string, MessageAttributeValue> $attributes
     *
     * @return array<string, string> The headers given to the serializer.
     */
    private function consumeFromSqs(array $attributes): array
    {
        $receivedHeaders = [];
        $serializer = $this->createMock(SerializerInterface::class);
        $serializer->expects($this->once())
            ->method('decode')
            ->willReturnCallback(function (array $encodedEnvelope) use (&$receivedHeaders): Envelope {
                $receivedHeaders = $encodedEnvelope['headers'];

                return new Envelope(new TestMessage('hello'));
            });

        $consumer = new SqsConsumer(
            $this->createMock(BusDriver::class),
            $this->createMock(MessageBusInterface::class),
            $serializer,
            'async'
        );
        $consumer->handle([
            'Records' => [
                [
                    'messageId' => '1',
                    'body' => 'hello',
                    'attributes' => [],
                    'messageAttributes' => array_map(static fn (MessageAttributeValue $attribute): array => [
                        'stringValue' => $attribute->getStringValue(),
                        'dataType' => $attribute->getDataType(),
                    ], $attributes),
                    'eventSource' => 'aws:sqs',
                    'eventSourceARN' => 'arn:aws:sqs:us-east-1:1234567890:test',
                ],
            ],
        ], new Context('', 0, '', ''));

        return $receivedHeaders;
    }
}

/**
 * @internal
 */
final class HeaderSerializerStub implements SerializerInterface
{
    /** @var array<string, string> */
    private $headers;

    /**
     * @param array<string, string> $headers
     */
    public function __construct(array $headers)
    {
        $this->headers = $headers;
    }

    public function decode(array $encodedEnvelope): Envelope
    {
        throw new \LogicException('Not implemented');
    }

    public function encode(Envelope $envelope): array
    {
        return ['body' => 'hello', 'headers' => $this->headers];
    }
}
