<?php declare(strict_types=1);

namespace RunAsRoot\MessageQueueRetry\Test\Unit\System\Config;

use Magento\Framework\App\Config\ScopeConfigInterface;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use RunAsRoot\MessageQueueRetry\System\Config\MessageQueueRetryConfig;

final class MessageQueueRetryConfigTest extends TestCase
{
    private MessageQueueRetryConfig $sut;
    private ScopeConfigInterface|MockObject $scopeConfigMock;

    protected function setUp(): void
    {
        $this->scopeConfigMock = $this->createMock(ScopeConfigInterface::class);
        $this->sut = new MessageQueueRetryConfig($this->scopeConfigMock);
    }

    public function testIsDelayQueueEnabled(): void
    {
        $configPath = 'message_queue_retry/general/enable_delay_queue';
        $this->scopeConfigMock->expects($this->once())->method('isSetFlag')->with($configPath)->willReturn(true);
        $this->assertTrue($this->sut->isDelayQueueEnabled());
    }

    /**
     * @dataProvider retentionValues
     */
    public function testRetentionMustBeAPositiveInteger(?string $value, int $expected): void
    {
        $this->scopeConfigMock->expects($this->once())->method('getValue')
            ->with('message_queue_retry/general/total_days_to_keep_messages')->willReturn($value);

        self::assertSame($expected, $this->sut->getTotalDaysToKeepMessages());
    }

    public static function retentionValues(): array
    {
        return [
            ['1', 1], ['90', 90], [null, 30], ['', 30], ['0', 30],
            ['-1', 30], ['invalid', 30], ['1.5', 30], ['3 days', 30],
        ];
    }
}
