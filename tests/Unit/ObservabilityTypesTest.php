<?php

declare(strict_types=1);

namespace Zarbinco\LaravelSepPcpos\Tests\Unit;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use ReflectionClass;
use RuntimeException;
use Throwable;
use Zarbinco\LaravelSepPcpos\Enums\PcPosFailureCategory;
use Zarbinco\LaravelSepPcpos\Enums\PcPosOperation;
use Zarbinco\LaravelSepPcpos\Events\PcPosOperationFailed;
use Zarbinco\LaravelSepPcpos\Events\PcPosOperationStarted;
use Zarbinco\LaravelSepPcpos\Events\PcPosOperationSucceeded;
use Zarbinco\LaravelSepPcpos\Exceptions\ApiHttpException;
use Zarbinco\LaravelSepPcpos\Exceptions\AuthenticationConfigurationException;
use Zarbinco\LaravelSepPcpos\Exceptions\AuthenticationException;
use Zarbinco\LaravelSepPcpos\Exceptions\MalformedResponseException;
use Zarbinco\LaravelSepPcpos\Exceptions\RemoteServiceException;
use Zarbinco\LaravelSepPcpos\Exceptions\RemoteValidationException;
use Zarbinco\LaravelSepPcpos\Exceptions\TransportConfigurationException;
use Zarbinco\LaravelSepPcpos\Exceptions\TransportException;
use Zarbinco\LaravelSepPcpos\Exceptions\UnexpectedResponseDataException;

final class ObservabilityTypesTest extends TestCase
{
    public function test_operation_values_match_every_public_client_method(): void
    {
        $this->assertSame([
            'receive_identifier',
            'purchase',
            'share_purchase',
            'iban_share_purchase',
            'inquiry',
            'reconcile',
            'cancel_pending',
            'bill_payment',
            'purchase_id_payment',
            'purchase_id_share_payment',
        ], array_column(PcPosOperation::cases(), 'value'));
    }

    #[DataProvider('failures')]
    public function test_failure_classification_is_specific_and_exact(
        Throwable $exception,
        PcPosFailureCategory $expected,
    ): void {
        $this->assertSame($expected, PcPosFailureCategory::fromThrowable($exception));
    }

    /** @return iterable<string, array{Throwable, PcPosFailureCategory}> */
    public static function failures(): iterable
    {
        yield 'authentication' => [new AuthenticationException('Synthetic.'), PcPosFailureCategory::Authentication];
        yield 'authentication configuration' => [new AuthenticationConfigurationException('Synthetic.'), PcPosFailureCategory::Authentication];
        yield 'configuration' => [new TransportConfigurationException('Synthetic.'), PcPosFailureCategory::Configuration];
        yield 'transport' => [new TransportException('Synthetic.'), PcPosFailureCategory::Transport];
        yield 'HTTP' => [new ApiHttpException(503), PcPosFailureCategory::Http];
        yield 'remote validation before HTTP' => [new RemoteValidationException([]), PcPosFailureCategory::RemoteValidation];
        yield 'remote service' => [new RemoteServiceException(1, null, 'test'), PcPosFailureCategory::RemoteService];
        yield 'malformed response' => [new MalformedResponseException, PcPosFailureCategory::MalformedResponse];
        yield 'unexpected data' => [new UnexpectedResponseDataException('test'), PcPosFailureCategory::UnexpectedResponseData];
        yield 'other' => [new RuntimeException('Synthetic.'), PcPosFailureCategory::Other];
    }

    public function test_public_events_are_readonly_and_expose_only_allow_listed_state(): void
    {
        $started = new ReflectionClass(PcPosOperationStarted::class);
        $succeeded = new ReflectionClass(PcPosOperationSucceeded::class);
        $failed = new ReflectionClass(PcPosOperationFailed::class);

        $this->assertTrue($started->isFinal());
        $this->assertTrue($started->isReadOnly());
        $this->assertSame(['operation'], array_map(static fn ($property): string => $property->getName(), $started->getProperties()));
        $this->assertSame(['operation'], array_map(static fn ($property): string => $property->getName(), $succeeded->getProperties()));
        $this->assertSame(['operation', 'category'], array_map(static fn ($property): string => $property->getName(), $failed->getProperties()));
        $this->assertFalse($started->implementsInterface('Illuminate\\Contracts\\Broadcasting\\ShouldBroadcast'));
        $this->assertFalse($succeeded->implementsInterface('Illuminate\\Contracts\\Broadcasting\\ShouldBroadcast'));
        $this->assertFalse($failed->implementsInterface('Illuminate\\Contracts\\Broadcasting\\ShouldBroadcast'));
    }
}
