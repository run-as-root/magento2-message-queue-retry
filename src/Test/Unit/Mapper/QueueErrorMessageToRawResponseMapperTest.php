<?php declare(strict_types=1);

namespace RunAsRoot\MessageQueueRetry\Test\Unit\Mapper;

use Magento\Framework\Controller\Result\Raw as RawResponse;
use PHPUnit\Framework\TestCase;
use RunAsRoot\MessageQueueRetry\Builder\MessageBodyDownloadFileNameBuilder;
use RunAsRoot\MessageQueueRetry\Exception\EmptyQueueMessageBodyException;
use RunAsRoot\MessageQueueRetry\Mapper\QueueErrorMessageToRawResponseMapper;
use RunAsRoot\MessageQueueRetry\Model\QueueErrorMessage;

final class QueueErrorMessageToRawResponseMapperTest extends TestCase
{
    private QueueErrorMessageToRawResponseMapper $sut;

    protected function setUp(): void
    {
        $this->sut = new QueueErrorMessageToRawResponseMapper(new MessageBodyDownloadFileNameBuilder());
    }

    /**
     * @dataProvider messageBodies
     */
    public function testMap(string $messageBody): void
    {
        $messageMock = $this->createMock(QueueErrorMessage::class);
        $rawResponseMock = $this->createMock(RawResponse::class);

        $contentLength = strlen($messageBody);
        $messageMock->expects($this->once())->method('getMessageBody')->willReturn($messageBody);
        $messageMock->expects($this->once())->method('getTopicName')->willReturn('sample_topic');
        $messageMock->expects($this->once())->method('getId')->willReturn('1');
        $fileName = 'sample_topic_1.json';

        $rawResponseMock->expects($this->once())->method('setHttpResponseCode')->with(200);
        $rawResponseMock->expects($this->exactly(5))->method('setHeader')->withConsecutive(
            ['Pragma', 'public', true],
            ['Cache-Control', 'must-revalidate, post-check=0, pre-check=0', true],
            ['Content-type', 'application/json', true],
            ['Content-Length', $contentLength, true],
            ['Content-Disposition', 'attachment; filename="' . $fileName . '"', true]
        );
        $rawResponseMock->expects($this->once())->method('setContents')->with($messageBody);

        $result = $this->sut->map($messageMock, $rawResponseMock);

        $this->assertEquals($rawResponseMock, $result);
    }

    public static function messageBodies(): array
    {
        return [['{"test": "test"}'], ['0']];
    }

    public function testItShouldThrowAnExceptionWhenMessageBodyIsEmpty(): void
    {
        $messageMock = $this->createMock(QueueErrorMessage::class);
        $rawResponseMock = $this->createMock(RawResponse::class);

        $messageMock->expects($this->once())->method('getMessageBody')->willReturn('');
        $this->expectException(EmptyQueueMessageBodyException::class);

        $this->sut->map($messageMock, $rawResponseMock);
    }
}
