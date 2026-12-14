<?php declare(strict_types=1);

namespace RunAsRoot\MessageQueueRetry\Test\Unit\Service;

use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use RunAsRoot\MessageQueueRetry\Exception\EmptyQueueMessageBodyException;
use RunAsRoot\MessageQueueRetry\Exception\InvalidPublisherConfigurationException;
use RunAsRoot\MessageQueueRetry\Model\QueueErrorMessage;
use RunAsRoot\MessageQueueRetry\Queue\Publisher;
use RunAsRoot\MessageQueueRetry\Repository\QueueErrorMessageRepository;
use RunAsRoot\MessageQueueRetry\Service\PublishMessageToQueueService;

final class PublishMessageToQueueServiceTest extends TestCase
{
    private PublishMessageToQueueService $sut;
    private Publisher|MockObject $publisherMock;
    private QueueErrorMessageRepository|MockObject $messageRepositoryMock;

    protected function setUp(): void
    {
        $this->publisherMock = $this->createMock(Publisher::class);
        $this->messageRepositoryMock = $this->createMock(QueueErrorMessageRepository::class);
        $this->sut = new PublishMessageToQueueService($this->publisherMock, $this->messageRepositoryMock);
    }

    public function testExecuteById(): void
    {
        $messageId = 1;
        $messageMock = $this->createMock(QueueErrorMessage::class);
        $this->messageRepositoryMock->expects($this->once())->method('findById')->with($messageId)
            ->willReturn($messageMock);
        $topicName = 'topic.name';
        $messageBody = 'message body';
        $messageMock->expects($this->once())->method('getTopicName')->willReturn($topicName);
        $messageMock->expects($this->once())->method('getMessageBody')->willReturn($messageBody);
        $this->publisherMock->expects($this->once())->method('publish')->with($topicName, $messageBody);
        $this->messageRepositoryMock->expects($this->once())->method('delete')->with($messageMock);

        $this->sut->executeById($messageId);
    }

    public function testExecuteByMessage(): void
    {
        $messageMock = $this->createMock(QueueErrorMessage::class);
        $topicName = 'topic.name';
        $messageBody = 'message body';
        $messageMock->expects($this->once())->method('getTopicName')->willReturn($topicName);
        $messageMock->expects($this->once())->method('getMessageBody')->willReturn($messageBody);
        $this->publisherMock->expects($this->once())->method('publish')->with($topicName, $messageBody);
        $this->messageRepositoryMock->expects($this->once())->method('delete')->with($messageMock);

        $this->sut->executeByMessage($messageMock);
    }

    public function testEmptyMessagesAreNeitherPublishedNorDeleted(): void
    {
        $message = $this->createMock(QueueErrorMessage::class);
        $message->method('getMessageBody')->willReturn('');
        $this->messageRepositoryMock->method('findById')->with(1)->willReturn($message);
        $this->publisherMock->expects($this->never())->method('publish');
        $this->messageRepositoryMock->expects($this->never())->method('delete');

        $this->expectException(EmptyQueueMessageBodyException::class);
        $this->sut->executeById(1);
    }

    public function testFailedPublishKeepsTheSavedMessage(): void
    {
        $message = $this->createMock(QueueErrorMessage::class);
        $message->method('getTopicName')->willReturn('erp');
        $message->method('getMessageBody')->willReturn('0');
        $this->publisherMock->expects($this->once())->method('publish')->with('erp', '0')
            ->willThrowException(new InvalidPublisherConfigurationException(__('Missing publisher')));
        $this->messageRepositoryMock->expects($this->never())->method('delete');

        $this->expectException(InvalidPublisherConfigurationException::class);
        $this->sut->executeByMessage($message);
    }
}
