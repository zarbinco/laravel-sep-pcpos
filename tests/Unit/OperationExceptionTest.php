<?php

declare(strict_types=1);

namespace Zarbinco\LaravelSepPcpos\Tests\Unit;

use PHPUnit\Framework\TestCase;
use Zarbinco\LaravelSepPcpos\Exceptions\PcPosException;
use Zarbinco\LaravelSepPcpos\Exceptions\RemoteServiceException;
use Zarbinco\LaravelSepPcpos\Exceptions\UnexpectedResponseDataException;

final class OperationExceptionTest extends TestCase
{
    public function test_remote_service_exception_exposes_safe_structured_metadata(): void
    {
        $description = "Remote detail\r\ntest-access-token test-terminal test-rrn";
        $exception = new RemoteServiceException(9, $description, 'purchase');

        $this->assertInstanceOf(PcPosException::class, $exception);
        $this->assertSame(9, $exception->errorCode());
        $this->assertSame($description, $exception->errorDescription());
        $this->assertSame('purchase', $exception->operation());
        $this->assertSame('SEP PC-POS rejected the purchase operation with service error 9.', $exception->getMessage());
        $this->assertStringNotContainsString('test-access-token', $exception->getMessage());
        $this->assertStringNotContainsString("\r", $exception->getMessage());
        $this->assertStringNotContainsString("\n", $exception->getMessage());
    }

    public function test_remote_service_description_may_be_null(): void
    {
        $exception = new RemoteServiceException(96, null, 'receive_identifier');

        $this->assertNull($exception->errorDescription());
    }

    public function test_unexpected_response_data_exception_is_safe_and_operation_specific(): void
    {
        $exception = new UnexpectedResponseDataException('purchase');

        $this->assertInstanceOf(PcPosException::class, $exception);
        $this->assertSame('purchase', $exception->operation());
        $this->assertSame('SEP PC-POS returned unexpected data for the purchase operation.', $exception->getMessage());
        $this->assertStringNotContainsString('test-raw-data', $exception->getMessage());
    }
}
