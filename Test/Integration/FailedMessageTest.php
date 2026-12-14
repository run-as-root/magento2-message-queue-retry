<?php

declare(strict_types=1);

namespace RunAsRoot\MessageQueueRetry\Test\Integration;

use Magento\Framework\Amqp\Config as AmqpConfig;
use Magento\Framework\Amqp\Queue;
use Magento\Framework\MessageQueue\Envelope;
use Magento\TestFramework\Fixture\AppIsolation;
use Magento\TestFramework\Fixture\Config;
use Magento\TestFramework\Fixture\DbIsolation;
use Magento\TestFramework\Helper\Bootstrap;
use PhpAmqpLib\Channel\AMQPChannel;
use PhpAmqpLib\Wire\AMQPTable;
use PHPUnit\Framework\TestCase;
use RunAsRoot\MessageQueueRetry\Config\QueueRetryConfigInterface;
use RunAsRoot\MessageQueueRetry\Model\ResourceModel\QueueErrorMessage\QueueErrorMessageCollection;

final class FailedMessageTest extends TestCase
{
    #[AppIsolation(true)]
    #[DbIsolation(true)]
    #[Config('message_queue_retry/general/enable_delay_queue', '1')]
    public function testAmqpRejectionAtTheLimitPersistsTheOriginalBodyAndAcknowledgesDelivery(): void
    {
        $objects = Bootstrap::getObjectManager();
        $topic = 'test.order.export';
        $objects->get('RunAsRootQueueRetryDataStorage')->merge([
            QueueRetryConfigInterface::CONFIG_KEY_NAME => [
                $topic => [QueueRetryConfigInterface::RETRY_LIMIT => 2],
            ],
        ]);

        $channel = $this->createMock(AMQPChannel::class);
        $channel->expects(self::once())->method('basic_ack')->with(42);
        $channel->expects(self::never())->method('basic_reject');
        $config = $this->createStub(AmqpConfig::class);
        $config->method('getChannel')->willReturn($channel);
        $queue = $objects->create(Queue::class, ['queueName' => $topic, 'amqpConfig' => $config]);
        $message = new Envelope('0', [
            'topic_name' => $topic,
            'delivery_tag' => 42,
            'application_headers' => new AMQPTable(['x-death' => [
                ['reason' => 'expired', 'queue' => $topic . '.delay', 'count' => 2],
                ['reason' => 'rejected', 'queue' => $topic, 'count' => 2],
            ]]),
        ]);

        $queue->reject($message, false, '');

        $failures = $objects->create(QueueErrorMessageCollection::class);
        $failures->addFieldToFilter('topic_name', $topic);
        self::assertCount(1, $failures);
        $failure = $failures->getFirstItem();
        self::assertSame(2, $failure->getTotalRetries());
        self::assertSame('0', $failure->getMessageBody());
        self::assertSame('', $failure->getFailureDescription());
    }
}
