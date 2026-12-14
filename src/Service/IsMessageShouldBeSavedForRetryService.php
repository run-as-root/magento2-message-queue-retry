<?php

declare(strict_types=1);

namespace RunAsRoot\MessageQueueRetry\Service;

use Magento\Framework\MessageQueue\EnvelopeInterface;
use RunAsRoot\MessageQueueRetry\Repository\Query\FindQueueRetryLimitByTopicNameQuery;
use RunAsRoot\MessageQueueRetry\System\Config\MessageQueueRetryConfig;

class IsMessageShouldBeSavedForRetryService
{
    public function __construct(
        private readonly MessageQueueRetryConfig $messageQueueRetryConfig,
        private readonly GetMessageRetriesCountService $getMessageRetriesCountService,
        private readonly FindQueueRetryLimitByTopicNameQuery $findQueueRetryLimitByTopicNameQuery
    ) {
    }

    public function execute(EnvelopeInterface $message): bool
    {
        if (!$this->messageQueueRetryConfig->isDelayQueueEnabled()) {
            return false;
        }

        $totalRetries = $this->getMessageRetriesCountService->execute($message);

        if ($totalRetries === 0) {
            return false;
        }

        $retryLimit = $this->getRetryLimit($message);

        return $retryLimit !== null && $totalRetries >= $retryLimit;
    }

    public function isRetryEnabledFor(EnvelopeInterface $message): bool
    {
        return $this->messageQueueRetryConfig->isDelayQueueEnabled() && $this->getRetryLimit($message) !== null;
    }

    private function getRetryLimit(EnvelopeInterface $message): ?int
    {
        $topicName = $message->getProperties()['topic_name'] ?? null;

        if (!is_string($topicName) || $topicName === '') {
            return null;
        }

        return $this->findQueueRetryLimitByTopicNameQuery->execute($topicName);
    }
}
