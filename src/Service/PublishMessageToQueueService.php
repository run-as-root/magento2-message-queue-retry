<?php

declare(strict_types=1);

namespace RunAsRoot\MessageQueueRetry\Service;

use RunAsRoot\MessageQueueRetry\Exception\EmptyQueueMessageBodyException;
use RunAsRoot\MessageQueueRetry\Exception\InvalidPublisherConfigurationException;
use RunAsRoot\MessageQueueRetry\Exception\InvalidQueueConnectionTypeException;
use RunAsRoot\MessageQueueRetry\Exception\MessageCouldNotBeDeletedException;
use RunAsRoot\MessageQueueRetry\Exception\MessageNotFoundException;
use RunAsRoot\MessageQueueRetry\Model\QueueErrorMessage;
use RunAsRoot\MessageQueueRetry\Queue\Publisher;
use RunAsRoot\MessageQueueRetry\Repository\QueueErrorMessageRepository;

class PublishMessageToQueueService
{
    public function __construct(
        private readonly Publisher $publisher,
        private readonly QueueErrorMessageRepository $messageRepository
    ) {
    }

    /**
     * @throws EmptyQueueMessageBodyException
     * @throws MessageCouldNotBeDeletedException
     * @throws MessageNotFoundException
     * @throws InvalidQueueConnectionTypeException
     * @throws InvalidPublisherConfigurationException
     */
    public function executeById(int $messageId): void
    {
        $this->executeByMessage($this->messageRepository->findById($messageId));
    }

    /**
     * @throws EmptyQueueMessageBodyException
     * @throws MessageCouldNotBeDeletedException
     * @throws InvalidQueueConnectionTypeException
     * @throws InvalidPublisherConfigurationException
     */
    public function executeByMessage(QueueErrorMessage $message): void
    {
        $body = $message->getMessageBody();

        if ($body === '') {
            throw new EmptyQueueMessageBodyException(__('Message body is empty'));
        }

        $this->publisher->publish($message->getTopicName(), $body);
        $this->messageRepository->delete($message);
    }
}
