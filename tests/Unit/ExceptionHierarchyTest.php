<?php

declare(strict_types=1);

namespace Zarbinco\LaravelSepPcpos\Tests\Unit;

use PHPUnit\Framework\TestCase;
use Zarbinco\LaravelSepPcpos\Exceptions\ApiHttpException;
use Zarbinco\LaravelSepPcpos\Exceptions\AuthenticationException;
use Zarbinco\LaravelSepPcpos\Exceptions\MalformedResponseException;
use Zarbinco\LaravelSepPcpos\Exceptions\PcPosException;
use Zarbinco\LaravelSepPcpos\Exceptions\RemoteValidationException;
use Zarbinco\LaravelSepPcpos\Exceptions\TransportConfigurationException;
use Zarbinco\LaravelSepPcpos\Exceptions\TransportException;

final class ExceptionHierarchyTest extends TestCase
{
    public function test_package_failures_share_a_common_root(): void
    {
        $exceptions = [
            new AuthenticationException('Authentication failed.'),
            new TransportConfigurationException('Configuration failed.'),
            new TransportException('Transport failed.'),
            new ApiHttpException(503),
            new RemoteValidationException(['BillId' => ['Invalid Bill ID']]),
            new MalformedResponseException,
        ];

        foreach ($exceptions as $exception) {
            $this->assertInstanceOf(PcPosException::class, $exception);
        }
    }

    public function test_http_and_validation_exceptions_expose_only_structured_safe_data(): void
    {
        $http = new ApiHttpException(401);
        $validation = new RemoteValidationException(['BillId' => ['شناسه نامعتبر است']]);

        $this->assertSame(401, $http->statusCode());
        $this->assertSame('SEP PC-POS API returned HTTP 401.', $http->getMessage());
        $this->assertSame(400, $validation->statusCode());
        $this->assertSame(['BillId' => ['شناسه نامعتبر است']], $validation->errors());
    }
}
