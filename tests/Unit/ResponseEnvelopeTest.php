<?php

declare(strict_types=1);

namespace Zarbinco\LaravelSepPcpos\Tests\Unit;

use PHPUnit\Framework\TestCase;
use ReflectionClass;
use Zarbinco\LaravelSepPcpos\Http\ResponseEnvelope;

final class ResponseEnvelopeTest extends TestCase
{
    public function test_successful_envelope_exposes_immutable_protocol_values(): void
    {
        $envelope = new ResponseEnvelope(true, 0, null, ['SerialNo' => 'test-serial']);

        $this->assertTrue($envelope->isSuccess());
        $this->assertSame(0, $envelope->errorCode());
        $this->assertNull($envelope->errorDescription());
        $this->assertSame(['SerialNo' => 'test-serial'], $envelope->data());
        $this->assertTrue($envelope->successful());
        $this->assertFalse($envelope->failed());
        $this->assertTrue((new ReflectionClass($envelope))->isReadOnly());
    }

    public function test_service_failure_preserves_description_and_null_data(): void
    {
        $envelope = new ResponseEnvelope(false, 9, 'Duplicate request', null);

        $this->assertFalse($envelope->isSuccess());
        $this->assertSame(9, $envelope->errorCode());
        $this->assertSame('Duplicate request', $envelope->errorDescription());
        $this->assertNull($envelope->data());
        $this->assertFalse($envelope->successful());
        $this->assertTrue($envelope->failed());
    }

    public function test_logically_inconsistent_envelope_is_failed_without_data_loss(): void
    {
        $envelope = new ResponseEnvelope(true, 9, 'Unexpected', []);

        $this->assertTrue($envelope->isSuccess());
        $this->assertSame([], $envelope->data());
        $this->assertFalse($envelope->successful());
        $this->assertTrue($envelope->failed());
    }
}
