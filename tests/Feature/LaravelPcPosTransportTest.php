<?php

declare(strict_types=1);

namespace Zarbinco\LaravelSepPcpos\Tests\Feature;

use Carbon\CarbonImmutable;
use GuzzleHttp\Exception\InvalidArgumentException as GuzzleInvalidArgumentException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;
use Zarbinco\LaravelSepPcpos\Auth\AccessToken;
use Zarbinco\LaravelSepPcpos\Contracts\PcPosTransport;
use Zarbinco\LaravelSepPcpos\Contracts\TokenProvider;
use Zarbinco\LaravelSepPcpos\Exceptions\ApiHttpException;
use Zarbinco\LaravelSepPcpos\Exceptions\MalformedResponseException;
use Zarbinco\LaravelSepPcpos\Exceptions\RemoteValidationException;
use Zarbinco\LaravelSepPcpos\Exceptions\TransportConfigurationException;
use Zarbinco\LaravelSepPcpos\Exceptions\TransportException;
use Zarbinco\LaravelSepPcpos\Http\LaravelPcPosTransport;
use Zarbinco\LaravelSepPcpos\Tests\Support\FakeTokenProvider;
use Zarbinco\LaravelSepPcpos\Tests\Support\OptionsCaptureMiddleware;
use Zarbinco\LaravelSepPcpos\Tests\TestCase;

final class LaravelPcPosTransportTest extends TestCase
{
    private const API_URL = 'https://pcpos.example.test';

    private FakeTokenProvider $tokens;

    protected function setUp(): void
    {
        parent::setUp();

        config()->set('sep-pcpos.enabled', true);
        config()->set('sep-pcpos.api_url', self::API_URL);
        config()->set('sep-pcpos.timeouts.connect', 5.0);
        config()->set('sep-pcpos.timeouts.request', 30.0);
        config()->set('sep-pcpos.tls.verify', true);
        config()->set('sep-pcpos.tls.ca_bundle', null);

        $this->tokens = $this->replaceTokenProvider($this->accessToken());
        Http::preventStrayRequests();
    }

    #[DataProvider('urlJoins')]
    public function test_base_url_and_relative_endpoint_are_joined_exactly(
        string $baseUrl,
        string $endpoint,
        string $expectedUrl,
    ): void {
        config()->set('sep-pcpos.api_url', $baseUrl);
        Http::fake(fn () => Http::response($this->successBody()));

        $this->transport()->post($endpoint, ['Amount' => 1000]);

        Http::assertSent(fn (Request $request): bool => $request->url() === $expectedUrl);
        Http::assertSentCount(1);
    }

    /**
     * @return iterable<string, array{string, string, string}>
     */
    public static function urlJoins(): iterable
    {
        yield 'no slashes' => [self::API_URL, 'v1/example', self::API_URL.'/v1/example'];
        yield 'base trailing slash' => [self::API_URL.'/', 'v1/example', self::API_URL.'/v1/example'];
        yield 'endpoint leading slash' => [self::API_URL, '/v1/example', self::API_URL.'/v1/example'];
        yield 'both slashes' => [self::API_URL.'/', '/v1/example', self::API_URL.'/v1/example'];
    }

    #[DataProvider('validBaseUrls')]
    public function test_supported_http_https_private_and_non_standard_base_urls_are_accepted(
        string $baseUrl,
        string $expectedUrl,
    ): void {
        config()->set('sep-pcpos.api_url', $baseUrl);
        Http::fake(fn () => Http::response($this->successBody()));

        $this->transport()->post('/v1/example');

        Http::assertSent(fn (Request $request): bool => $request->url() === $expectedUrl);
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function validBaseUrls(): iterable
    {
        yield 'HTTP DNS' => ['http://pcpos.example.test', 'http://pcpos.example.test/v1/example'];
        yield 'HTTPS DNS' => ['https://pcpos.example.test', 'https://pcpos.example.test/v1/example'];
        yield 'private IPv4' => ['http://192.168.1.20:5000', 'http://192.168.1.20:5000/v1/example'];
        yield 'non-standard TLS port' => ['https://10.0.0.10:8443', 'https://10.0.0.10:8443/v1/example'];
    }

    #[DataProvider('invalidEndpoints')]
    public function test_invalid_or_origin_overriding_endpoint_is_rejected_before_authentication(string $endpoint): void
    {
        Http::fake();

        try {
            $this->transport()->post($endpoint);
            $this->fail('A transport configuration exception was not thrown.');
        } catch (TransportConfigurationException $exception) {
            $this->assertSame('SEP PC-POS API endpoint is invalid.', $exception->getMessage());
            $this->assertSame(0, $this->tokens->tokenCalls);
        }

        Http::assertNothingSent();
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function invalidEndpoints(): iterable
    {
        yield 'empty' => [''];
        yield 'whitespace' => ['   '];
        yield 'slash only' => ['/'];
        yield 'query only' => ['?value=test'];
        yield 'absolute HTTPS URL' => ['https://other.example/path'];
        yield 'absolute HTTP URL' => ['http://other.example/path'];
        yield 'scheme relative URL' => ['//other.example/path'];
        yield 'parent path' => ['../example'];
        yield 'embedded parent path' => ['v1/../example'];
        yield 'encoded parent path' => ['v1/%2e%2e/example'];
        yield 'CRLF' => ["v1/example\r\nX-Test: value"];
        yield 'backslash' => ['v1\\example'];
    }

    public function test_missing_api_url_is_rejected_before_token_or_http(): void
    {
        config()->set('sep-pcpos.api_url', null);
        Http::fake();

        $this->expectException(TransportConfigurationException::class);
        $this->expectExceptionMessage('requires api_url');

        try {
            $this->transport()->post('/v1/example');
        } finally {
            $this->assertSame(0, $this->tokens->tokenCalls);
            Http::assertNothingSent();
        }
    }

    public function test_disabled_package_is_rejected_before_token_or_http(): void
    {
        config()->set('sep-pcpos.enabled', false);
        Http::fake();

        $this->expectException(TransportConfigurationException::class);
        $this->expectExceptionMessage('disabled');

        try {
            $this->transport()->post('/v1/example');
        } finally {
            $this->assertSame(0, $this->tokens->tokenCalls);
            Http::assertNothingSent();
        }
    }

    #[DataProvider('invalidBaseUrls')]
    public function test_malformed_or_credential_bearing_base_url_is_rejected(mixed $baseUrl): void
    {
        config()->set('sep-pcpos.api_url', $baseUrl);
        Http::fake();

        try {
            $this->transport()->post('/v1/example');
            $this->fail('A transport configuration exception was not thrown.');
        } catch (TransportConfigurationException $exception) {
            $this->assertStringContainsString('invalid', strtolower($exception->getMessage()));
            $this->assertSame(0, $this->tokens->tokenCalls);
        }

        Http::assertNothingSent();
    }

    /**
     * @return iterable<string, array{mixed}>
     */
    public static function invalidBaseUrls(): iterable
    {
        yield 'relative URL' => ['pcpos.example.test'];
        yield 'unsupported scheme' => ['ftp://pcpos.example.test'];
        yield 'URL user info' => ['https://user:password@pcpos.example.test'];
        yield 'CRLF' => ["https://pcpos.example.test\r\nX-Test: value"];
        yield 'invalid configured type' => [['https://pcpos.example.test']];
    }

    public function test_json_post_uses_authorization_accept_and_exact_payload(): void
    {
        Http::fake(fn () => Http::response($this->successBody()));
        $payload = ['Amount' => 1000, 'Nested' => ['Value' => 'test']];

        $this->transport()->post('/v1/example', $payload);

        $this->assertSame(1, $this->tokens->tokenCalls);
        Http::assertSent(function (Request $request) use ($payload): bool {
            $this->assertSame('POST', $request->method());
            $this->assertTrue($request->hasHeader('Accept', 'application/json'));
            $this->assertTrue($request->hasHeader('Content-Type', 'application/json'));
            $this->assertTrue($request->hasHeader('Authorization', 'Bearer test-access-token'));
            $this->assertSame($payload, $request->data());

            return true;
        });
    }

    public function test_null_payload_sends_post_without_inventing_json_body(): void
    {
        Http::fake(fn () => Http::response($this->successBody()));

        $this->transport()->post('/v1/example', null);

        Http::assertSent(function (Request $request): bool {
            $this->assertSame('POST', $request->method());
            $this->assertTrue($request->hasHeader('Accept', 'application/json'));
            $this->assertFalse($request->hasHeader('Content-Type'));
            $this->assertSame('', $request->body());
            $this->assertSame([], $request->data());

            return true;
        });
    }

    public function test_timeouts_and_custom_ca_bundle_are_applied(): void
    {
        config()->set('sep-pcpos.timeouts.connect', 2.5);
        config()->set('sep-pcpos.timeouts.request', 18.75);
        config()->set('sep-pcpos.tls.ca_bundle', 'certificates/test-ca.pem');
        $capture = new OptionsCaptureMiddleware;
        $this->httpFactory()->globalMiddleware($capture);
        Http::fake(fn () => Http::response($this->successBody()));

        $this->transport()->post('/v1/example');

        $this->assertSame(2.5, $capture->options['connect_timeout']);
        $this->assertSame(18.75, $capture->options['timeout']);
        $this->assertSame('certificates/test-ca.pem', $capture->options['verify']);
    }

    public function test_tls_verification_defaults_to_true_and_can_be_explicitly_disabled(): void
    {
        $capture = new OptionsCaptureMiddleware;
        $this->httpFactory()->globalMiddleware($capture);
        Http::fake(fn () => Http::response($this->successBody()));

        $this->transport()->post('/v1/example');
        $this->assertTrue($capture->options['verify']);

        config()->set('sep-pcpos.tls.verify', false);
        $this->transport()->post('/v1/example');
        $this->assertFalse($capture->options['verify']);
    }

    public function test_unsafe_token_type_is_rejected_without_http(): void
    {
        $unsafeType = "Bearer\r\nX-Test";
        $this->tokens = $this->replaceTokenProvider($this->accessToken($unsafeType));
        Http::fake();

        try {
            $this->transport()->post('/v1/example');
            $this->fail('A transport configuration exception was not thrown.');
        } catch (TransportConfigurationException $exception) {
            $this->assertStringContainsString('authentication metadata is unsafe', $exception->getMessage());
            $this->assertStringNotContainsString($unsafeType, $exception->getMessage());
        }

        $this->assertSame(1, $this->tokens->tokenCalls);
        Http::assertNothingSent();
    }

    public function test_crlf_access_token_is_rejected_without_http_or_secret_exposure(): void
    {
        $unsafeToken = "test-access-token\r\nX-Test: secret";
        $this->tokens = $this->replaceTokenProvider($this->accessToken('Bearer', $unsafeToken));
        Http::fake();

        try {
            $this->transport()->post('/v1/example');
            $this->fail('A transport configuration exception was not thrown.');
        } catch (TransportConfigurationException $exception) {
            $this->assertStringNotContainsString($unsafeToken, $exception->getMessage());
        }

        $this->assertSame(1, $this->tokens->tokenCalls);
        Http::assertNothingSent();
    }

    public function test_json_serialization_failure_is_local_sanitized_and_not_retried(): void
    {
        $payload = ['Amount' => INF, 'Secret' => 'test-secret-payload'];
        Http::fake();

        try {
            $this->transport()->post('/v1/example', $payload);
            $this->fail('A transport configuration exception was not thrown.');
        } catch (TransportConfigurationException $exception) {
            $this->assertSame('SEP PC-POS API request could not be prepared.', $exception->getMessage());
            $this->assertInstanceOf(GuzzleInvalidArgumentException::class, $exception->getPrevious());
            $this->assertStringNotContainsString('test-secret-payload', $exception->getMessage());
        }

        $this->assertSame(1, $this->tokens->tokenCalls);
        $this->assertSame(0, $this->tokens->refreshCalls);
        $this->assertSame(0, $this->tokens->forgetCalls);
        Http::assertNothingSent();
    }

    public function test_resolving_transport_is_lazy_and_singleton(): void
    {
        Http::fake();

        $first = $this->transport();
        $second = $this->transport();

        $this->assertInstanceOf(LaravelPcPosTransport::class, $first);
        $this->assertSame($first, $second);
        $this->assertSame(0, $this->tokens->tokenCalls);
        Http::assertNothingSent();
    }

    public function test_valid_success_envelope_is_parsed_with_nested_object_data(): void
    {
        Http::fake(fn () => Http::response(
            '{"IsSuccess":true,"ErrorCode":0,"ErrorDescription":null,"Data":{"SerialNo":"test-serial","Meta":{"Count":1}}}',
        ));

        $envelope = $this->transport()->post('/v1/example');

        $this->assertTrue($envelope->isSuccess());
        $this->assertSame(0, $envelope->errorCode());
        $this->assertNull($envelope->errorDescription());
        $this->assertSame(['SerialNo' => 'test-serial', 'Meta' => ['Count' => 1]], $envelope->data());
        $this->assertTrue($envelope->successful());
        $this->assertFalse($envelope->failed());
    }

    public function test_empty_data_object_is_accepted_but_data_list_is_not(): void
    {
        Http::fakeSequence()
            ->push('{"IsSuccess":true,"ErrorCode":0,"ErrorDescription":null,"Data":{}}')
            ->push('{"IsSuccess":true,"ErrorCode":0,"ErrorDescription":null,"Data":[]}');

        $this->assertSame([], $this->transport()->post('/v1/example')->data());

        $this->expectException(MalformedResponseException::class);
        $this->transport()->post('/v1/example');
    }

    public function test_service_failure_returns_envelope_without_http_exception(): void
    {
        Http::fake(fn () => Http::response(
            '{"IsSuccess":false,"ErrorCode":9,"ErrorDescription":"Duplicate request","Data":null}',
        ));

        $envelope = $this->transport()->post('/v1/example');

        $this->assertFalse($envelope->isSuccess());
        $this->assertSame(9, $envelope->errorCode());
        $this->assertSame('Duplicate request', $envelope->errorDescription());
        $this->assertFalse($envelope->successful());
        $this->assertTrue($envelope->failed());
    }

    public function test_type_valid_inconsistent_envelope_is_preserved_as_failed(): void
    {
        Http::fake(fn () => Http::response(
            '{"IsSuccess":true,"ErrorCode":9,"ErrorDescription":"Unexpected","Data":null}',
        ));

        $envelope = $this->transport()->post('/v1/example');

        $this->assertTrue($envelope->isSuccess());
        $this->assertSame(9, $envelope->errorCode());
        $this->assertFalse($envelope->successful());
        $this->assertTrue($envelope->failed());
    }

    #[DataProvider('malformedSuccessResponses')]
    public function test_malformed_success_response_is_rejected_without_raw_body(string $body): void
    {
        Http::fake(fn () => Http::response($body, 200));

        try {
            $this->transport()->post('/v1/example');
            $this->fail('A malformed response exception was not thrown.');
        } catch (MalformedResponseException $exception) {
            $this->assertSame('SEP PC-POS returned an invalid response envelope.', $exception->getMessage());

            if ($body !== '') {
                $this->assertStringNotContainsString($body, $exception->getMessage());
            }
        }
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function malformedSuccessResponses(): iterable
    {
        yield 'invalid JSON' => ['{"IsSuccess":'];
        yield 'empty body' => [''];
        yield 'JSON null' => ['null'];
        yield 'JSON scalar' => ['"value"'];
        yield 'top-level list' => ['[]'];
        yield 'missing IsSuccess' => ['{"ErrorCode":0,"ErrorDescription":null,"Data":{}}'];
        yield 'missing ErrorCode' => ['{"IsSuccess":true,"ErrorDescription":null,"Data":{}}'];
        yield 'missing ErrorDescription' => ['{"IsSuccess":true,"ErrorCode":0,"Data":{}}'];
        yield 'missing Data' => ['{"IsSuccess":true,"ErrorCode":0,"ErrorDescription":null}'];
        yield 'string IsSuccess' => ['{"IsSuccess":"true","ErrorCode":0,"ErrorDescription":null,"Data":{}}'];
        yield 'string ErrorCode' => ['{"IsSuccess":true,"ErrorCode":"0","ErrorDescription":null,"Data":{}}'];
        yield 'float ErrorCode' => ['{"IsSuccess":true,"ErrorCode":0.0,"ErrorDescription":null,"Data":{}}'];
        yield 'array ErrorDescription' => ['{"IsSuccess":true,"ErrorCode":0,"ErrorDescription":[],"Data":{}}'];
        yield 'scalar Data' => ['{"IsSuccess":true,"ErrorCode":0,"ErrorDescription":null,"Data":"secret"}'];
        yield 'list Data' => ['{"IsSuccess":true,"ErrorCode":0,"ErrorDescription":null,"Data":[{"Value":1}]}'];
        yield 'malformed Unicode' => ["{\"IsSuccess\":true,\"ErrorCode\":0,\"ErrorDescription\":null,\"Data\":{\"Value\":\"\xB1\x31\"}}"];
    }

    public function test_documented_model_state_response_is_normalized_with_unicode(): void
    {
        Http::fake(fn () => Http::response([
            'Message' => 'The request is invalid.',
            'ModelState' => [
                'BillId' => ['Invalid Bill ID', 'شناسه قبض نامعتبر است'],
                'Amount' => ['Amount is required'],
            ],
        ], 400));

        try {
            $this->transport()->post('/v1/example');
            $this->fail('A remote validation exception was not thrown.');
        } catch (RemoteValidationException $exception) {
            $this->assertSame(400, $exception->statusCode());
            $this->assertSame([
                'BillId' => ['Invalid Bill ID', 'شناسه قبض نامعتبر است'],
                'Amount' => ['Amount is required'],
            ], $exception->errors());
            $this->assertStringNotContainsString('Invalid Bill ID', $exception->getMessage());
        }
    }

    #[DataProvider('malformedModelStates')]
    public function test_malformed_model_state_uses_generic_http_exception(string $body): void
    {
        Http::fake(fn () => Http::response($body, 400));

        try {
            $this->transport()->post('/v1/example');
            $this->fail('An API HTTP exception was not thrown.');
        } catch (ApiHttpException $exception) {
            $this->assertNotInstanceOf(RemoteValidationException::class, $exception);
            $this->assertSame(400, $exception->statusCode());
        }
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function malformedModelStates(): iterable
    {
        yield 'invalid JSON' => ['{"Message":'];
        yield 'scalar ModelState' => ['{"Message":"The request is invalid.","ModelState":"invalid"}'];
        yield 'empty field key' => ['{"Message":"The request is invalid.","ModelState":{" ":["Invalid"]}}'];
        yield 'scalar field value' => ['{"Message":"The request is invalid.","ModelState":{"BillId":"Invalid"}}'];
        yield 'nested object field value' => ['{"Message":"The request is invalid.","ModelState":{"BillId":{"Error":"Invalid"}}}'];
        yield 'non-string message' => ['{"Message":"The request is invalid.","ModelState":{"BillId":[9]}}'];
        yield 'missing Message' => ['{"ModelState":{"BillId":["Invalid"]}}'];
    }

    #[DataProvider('httpFailureStatuses')]
    public function test_non_successful_http_status_is_sanitized_and_never_retried(int $status): void
    {
        Http::fake(fn () => Http::response([
            'Message' => 'test-access-token test-secret-password',
        ], $status));

        try {
            $this->transport()->post('/v1/example', ['Secret' => 'request-secret']);
            $this->fail('An API HTTP exception was not thrown.');
        } catch (ApiHttpException $exception) {
            $this->assertSame($status, $exception->statusCode());
            $this->assertStringNotContainsString('test-access-token', $exception->getMessage());
            $this->assertStringNotContainsString('test-secret-password', $exception->getMessage());
            $this->assertStringNotContainsString('request-secret', $exception->getMessage());
        }

        $this->assertSame(1, $this->tokens->tokenCalls);
        $this->assertSame(0, $this->tokens->refreshCalls);
        $this->assertSame(0, $this->tokens->forgetCalls);
        Http::assertSentCount(1);
    }

    /**
     * @return iterable<string, array{int}>
     */
    public static function httpFailureStatuses(): iterable
    {
        yield '401' => [401];
        yield '403' => [403];
        yield '404' => [404];
        yield '429' => [429];
        yield '500' => [500];
        yield '502' => [502];
        yield '503' => [503];
    }

    public function test_connection_failure_is_wrapped_preserved_and_not_retried(): void
    {
        $attempts = 0;
        Http::fake(function () use (&$attempts): never {
            $attempts++;

            throw new ConnectionException('synthetic timeout containing test-access-token');
        });

        try {
            $this->transport()->post('/v1/example');
            $this->fail('A transport exception was not thrown.');
        } catch (TransportException $exception) {
            $this->assertSame('Unable to communicate with the SEP PC-POS API.', $exception->getMessage());
            $this->assertInstanceOf(ConnectionException::class, $exception->getPrevious());
            $this->assertStringNotContainsString('test-access-token', $exception->getMessage());
        }

        $this->assertSame(1, $attempts);
        $this->assertSame(1, $this->tokens->tokenCalls);
        $this->assertSame(0, $this->tokens->refreshCalls);
        $this->assertSame(0, $this->tokens->forgetCalls);
    }

    private function transport(): PcPosTransport
    {
        $transport = $this->app?->make(PcPosTransport::class);
        $this->assertInstanceOf(PcPosTransport::class, $transport);

        return $transport;
    }

    private function replaceTokenProvider(AccessToken $token): FakeTokenProvider
    {
        $provider = new FakeTokenProvider($token);
        $this->app?->instance(TokenProvider::class, $provider);

        return $provider;
    }

    private function accessToken(string $type = 'Bearer', string $value = 'test-access-token'): AccessToken
    {
        return new AccessToken($value, $type, CarbonImmutable::now()->addHour());
    }

    private function successBody(): string
    {
        return '{"IsSuccess":true,"ErrorCode":0,"ErrorDescription":null,"Data":{"SerialNo":"test-serial"}}';
    }

    private function httpFactory(): Factory
    {
        $factory = $this->app?->make(Factory::class);
        $this->assertInstanceOf(Factory::class, $factory);

        return $factory;
    }
}
