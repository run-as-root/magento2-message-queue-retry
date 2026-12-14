<?php

declare(strict_types=1);

namespace RunAsRoot\MessageQueueRetry\Plugin;

use Magento\Framework\MessageQueue\EnvelopeInterface;
use Magento\Framework\MessageQueue\QueueInterface;
use RunAsRoot\MessageQueueRetry\Exception\MessageCouldNotBeCreatedException;
use RunAsRoot\MessageQueueRetry\Service\IsMessageShouldBeSavedForRetryService;
use RunAsRoot\MessageQueueRetry\Service\SaveFailedMessageService;

class HandleQueueMessageRejectPlugin
{
    public function __construct(
        private readonly IsMessageShouldBeSavedForRetryService $isMessageShouldBeSavedForRetryService,
        private readonly SaveFailedMessageService $saveFailedMessageService
    ) {
    }

    /**
     * @throws MessageCouldNotBeCreatedException
     */
    public function aroundReject(
        QueueInterface $subject,
        callable $proceed,
        EnvelopeInterface $envelope,
        bool $requeue = true,
        ?string $rejectionMessage = null
    ): void {
        if ($rejectionMessage === null) {
            $proceed($envelope, $requeue, $rejectionMessage);
            return;
        }

        $skipRetry = str_contains($rejectionMessage, 'MESSAGE_QUEUE_SKIP_RETRY');
        $shouldAcknowledge = $skipRetry
            ? $this->isMessageShouldBeSavedForRetryService->isRetryEnabledFor($envelope)
            : $this->isMessageShouldBeSavedForRetryService->execute($envelope);

        if (!$shouldAcknowledge) {
            $proceed($envelope, $requeue, $rejectionMessage);
            return;
        }

        if (!$skipRetry) {
            $this->saveFailedMessageService->execute($envelope, $rejectionMessage);
        }

        $subject->acknowledge($envelope);
    }
}
