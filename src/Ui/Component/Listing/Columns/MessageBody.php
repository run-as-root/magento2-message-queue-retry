<?php

declare(strict_types=1);

namespace RunAsRoot\MessageQueueRetry\Ui\Component\Listing\Columns;

use Magento\Ui\Component\Listing\Columns\Column;

class MessageBody extends Column
{
    private const PREVIEW_LENGTH = 100;

    /**
     * @param array<string, mixed> $dataSource
     * @return array<string, mixed>
     */
    public function prepareDataSource(array $dataSource): array
    {
        if (empty($dataSource['data']['items'])) {
            return $dataSource;
        }

        foreach ($dataSource['data']['items'] as &$item) {
            $body = $item['message_body'] ?? '';

            if (mb_strlen($body, 'UTF-8') <= self::PREVIEW_LENGTH) {
                continue;
            }

            $item['message_body'] = mb_substr($body, 0, self::PREVIEW_LENGTH, 'UTF-8') . '...';
        }

        return $dataSource;
    }
}
