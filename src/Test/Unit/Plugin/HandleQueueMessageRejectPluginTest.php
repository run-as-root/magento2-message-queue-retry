<?php

declare(strict_types=1);

namespace RunAsRoot\MessageQueueRetry\Test\Unit\Plugin;

use Magento\Framework\MessageQueue\Envelope;
use Magento\Framework\MessageQueue\QueueInterface;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use RunAsRoot\MessageQueueRetry\Exception\MessageCouldNotBeCreatedException;
use RunAsRoot\MessageQueueRetry\Plugin\HandleQueueMessageRejectPlugin;
use RunAsRoot\MessageQueueRetry\Service\IsMessageShouldBeSavedForRetryService;
use RunAsRoot\MessageQueueRetry\Service\SaveFailedMessageService;

final class HandleQueueMessageRejectPluginTest extends TestCase
{
    private IsMessageShouldBeSavedForRetryService|MockObject $isMessageShouldBeSavedForRetryServiceMock;
    private SaveFailedMessageService|MockObject $saveFailedMessageServiceMock;
    private QueueInterface|MockObject $queueMock;
    private HandleQueueMessageRejectPlugin $sut;
    private bool $isProceedCalled;
    private \Closure $testProceedFn;

    public function setUp(): void
    {
        $this->isMessageShouldBeSavedForRetryServiceMock = $this->createMock(IsMessageShouldBeSavedForRetryService::class);
        $this->saveFailedMessageServiceMock = $this->createMock(SaveFailedMessageService::class);
        $this->queueMock = $this->createMock(QueueInterface::class);

        $this->isProceedCalled = false;
        $this->testProceedFn = fn () => $this->isProceedCalled = true;

        $this->sut = new HandleQueueMessageRejectPlugin(
            $this->isMessageShouldBeSavedForRetryServiceMock,
            $this->saveFailedMessageServiceMock
        );
    }

    /**
     * @dataProvider failureReasons
     */
    public function testItShouldSaveFailedMessageAndNotProceed(string $testError): void
    {
        $message = new Envelope('body');

        $this->isMessageShouldBeSavedForRetryServiceMock->expects($this->once())->method('execute')->willReturn(true);
        $this->saveFailedMessageServiceMock->expects($this->once())->method('execute')->with($message, $testError);
        $this->queueMock->expects($this->once())->method('acknowledge');

        $this->sut->aroundReject(
            $this->queueMock,
            $this->testProceedFn,
            $message,
            false,
            $testError
        );

        self::assertFalse($this->isProceedCalled);
    }

    public static function failureReasons(): array
    {
        return [['test error'], [''], ['0']];
    }

    public function testItDoesNotAcknowledgeWhenSavingTheFailureThrows(): void
    {
        $this->isMessageShouldBeSavedForRetryServiceMock->method('execute')->willReturn(true);
        $this->saveFailedMessageServiceMock->method('execute')
            ->willThrowException(new MessageCouldNotBeCreatedException(__('Save failed')));
        $this->queueMock->expects($this->never())->method('acknowledge');
        $this->queueMock->expects($this->never())->method('reject');

        $this->expectException(MessageCouldNotBeCreatedException::class);
        $this->sut->aroundReject($this->queueMock, $this->queueMock->reject(...), new Envelope('body'), false, 'Error');
    }

    public function testItProceedIfMessageShouldNotBeSavedForRetry(): void
    {
        $testError = 'test error';

        $this->isMessageShouldBeSavedForRetryServiceMock->expects($this->once())->method('execute')->willReturn(false);
        $this->saveFailedMessageServiceMock->expects($this->never())->method('execute');

        $this->sut->aroundReject(
            $this->queueMock,
            $this->testProceedFn,
            new Envelope('body'),
            false,
            $testError
        );

        self::assertTrue($this->isProceedCalled);
    }

    public function testItProceedsWhenTheRejectionReasonIsOmitted(): void
    {
        $this->saveFailedMessageServiceMock->expects($this->never())->method('execute');
        $this->isMessageShouldBeSavedForRetryServiceMock->expects($this->never())->method('execute');

        $this->sut->aroundReject(
            $this->queueMock,
            $this->testProceedFn,
            new Envelope('body')
        );

        self::assertTrue($this->isProceedCalled);
    }

    public function testSkipMarkerDoesNotAcknowledgeAnUnmanagedMessage(): void
    {
        $message = new Envelope('body', ['topic_name' => 'other']);
        $reason = 'MESSAGE_QUEUE_SKIP_RETRY';
        $this->queueMock->expects($this->never())->method('acknowledge');
        $this->saveFailedMessageServiceMock->expects($this->never())->method('execute');
        $this->isMessageShouldBeSavedForRetryServiceMock->expects($this->once())
            ->method('isRetryEnabledFor')->with($message)->willReturn(false);
        $proceed = $this->createMock(QueueInterface::class);
        $proceed->expects($this->once())->method('reject')->with($message, false, $reason);

        $this->sut->aroundReject($this->queueMock, $proceed->reject(...), $message, false, $reason);
    }

    /**
     * @dataProvider skipRetryDataProvider
     */
    public function testItAcknowledgesAnExplicitSkipOnAManagedTopic(string $exceptionMessage): void
    {
        $message = new Envelope('body', ['topic_name' => 'erp']);
        $this->saveFailedMessageServiceMock->expects($this->never())->method('execute');
        $this->isMessageShouldBeSavedForRetryServiceMock->expects($this->never())->method('execute');
        $this->isMessageShouldBeSavedForRetryServiceMock->expects($this->once())
            ->method('isRetryEnabledFor')->with($message)->willReturn(true);
        $this->queueMock->expects($this->once())->method('acknowledge')->with($message);

        $this->sut->aroundReject($this->queueMock, $this->testProceedFn, $message, false, $exceptionMessage);

        self::assertFalse($this->isProceedCalled);
    }

    public function skipRetryDataProvider(): array
    {
        return [
            ['Some Error MESSAGE_QUEUE_SKIP_RETRY'],
            ['MESSAGE_QUEUE_SKIP_RETRY'],
            ['Some Error MESSAGE_QUEUE_SKIP_RETRY Some Error'],
            ['Some Error MESSAGE_QUEUE_SKIP_RETRY Some Error MESSAGE_QUEUE_SKIP_RETRY'],
        ];
    }
}
