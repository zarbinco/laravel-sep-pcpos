<?php

declare(strict_types=1);

namespace Zarbinco\LaravelSepPcpos\Tests\Feature;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;
use Zarbinco\LaravelSepPcpos\Auth\IdentityServerTokenClient;
use Zarbinco\LaravelSepPcpos\Contracts\TokenClient;
use Zarbinco\LaravelSepPcpos\Exceptions\AuthenticationConfigurationException;
use Zarbinco\LaravelSepPcpos\Exceptions\AuthenticationException;
use Zarbinco\LaravelSepPcpos\Exceptions\InvalidRefreshTokenException;
use Zarbinco\LaravelSepPcpos\Tests\Support\OptionsCaptureMiddleware;
use Zarbinco\LaravelSepPcpos\Tests\TestCase;

final class IdentityServerTokenClientTest extends TestCase
{
    private const IDENTITY_URL = 'https://identity.example.test/custom/oauth-token';

    protected function setUp(): void
    {
        parent::setUp();

        config()->set('sep-pcpos.enabled', true);
        config()->set('sep-pcpos.identity_url', self::IDENTITY_URL);
        config()->set('sep-pcpos.scope', 'scope-one offline_access');
        config()->set('sep-pcpos.credentials.username', 'body-user');
        config()->set('sep-pcpos.credentials.password', 'body-secret');
        config()->set('sep-pcpos.basic_auth.username', null);
        config()->set('sep-pcpos.basic_auth.password', null);

        Http::preventStrayRequests();
    }

    public function test_password_grant_uses_exact_endpoint_and_form_body_without_basic_auth(): void
    {
        $capture = new OptionsCaptureMiddleware;
        $this->httpFactory()->globalMiddleware($capture);
        Http::fake([
            self::IDENTITY_URL => Http::response($this->validPayload()),
        ]);

        $response = $this->client()->passwordGrant();

        $this->assertSame('test-access-token', $response->accessToken());
        $this->assertSame('Bearer', $response->tokenType());
        $this->assertSame(3600, $response->expiresIn());
        $this->assertNull($response->refreshToken());
        $this->assertTrue($capture->options['verify']);

        Http::assertSent(function (Request $request): bool {
            $this->assertSame(self::IDENTITY_URL, $request->url());
            $this->assertSame('POST', $request->method());
            $this->assertTrue($request->isForm());
            $this->assertTrue($request->hasHeader('Accept', 'application/json'));
            $this->assertFalse($request->hasHeader('Authorization'));
            $this->assertSame([
                'grant_type' => 'password',
                'username' => 'body-user',
                'password' => 'body-secret',
                'scope' => 'scope-one offline_access',
            ], $request->data());

            return true;
        });
    }

    public function test_basic_auth_and_http_options_are_applied_independently(): void
    {
        config()->set('sep-pcpos.basic_auth.username', 'basic-user');
        config()->set('sep-pcpos.basic_auth.password', 'basic-secret');
        config()->set('sep-pcpos.timeouts.connect', 2.5);
        config()->set('sep-pcpos.timeouts.request', 18);
        config()->set('sep-pcpos.tls.verify', true);
        config()->set('sep-pcpos.tls.ca_bundle', 'certificates/test-ca.pem');

        $capture = new OptionsCaptureMiddleware;
        $this->httpFactory()->globalMiddleware($capture);
        Http::fake([self::IDENTITY_URL => Http::response($this->validPayload())]);

        $this->client()->passwordGrant();

        $this->assertSame(2.5, $capture->options['connect_timeout']);
        $this->assertSame(18.0, $capture->options['timeout']);
        $this->assertSame('certificates/test-ca.pem', $capture->options['verify']);
        $this->assertSame(['basic-user', 'basic-secret'], $capture->options['auth']);

        Http::assertSent(function (Request $request): bool {
            $this->assertSame('body-user', $request['username']);
            $this->assertSame('body-secret', $request['password']);

            return true;
        });
    }

    public function test_tls_verification_can_be_explicitly_disabled(): void
    {
        config()->set('sep-pcpos.tls.verify', false);
        $capture = new OptionsCaptureMiddleware;
        $this->httpFactory()->globalMiddleware($capture);
        Http::fake([self::IDENTITY_URL => Http::response($this->validPayload())]);

        $this->client()->passwordGrant();

        $this->assertFalse($capture->options['verify']);
    }

    public function test_refresh_grant_uses_refresh_token_and_scope_without_body_credentials(): void
    {
        Http::fake([self::IDENTITY_URL => Http::response($this->validPayload('rotated-refresh-token'))]);

        $response = $this->client()->refreshGrant('test-refresh-token');

        $this->assertSame('rotated-refresh-token', $response->refreshToken());
        Http::assertSent(function (Request $request): bool {
            $this->assertSame([
                'grant_type' => 'refresh_token',
                'refresh_token' => 'test-refresh-token',
                'scope' => 'scope-one offline_access',
            ], $request->data());
            $this->assertArrayNotHasKey('username', $request->data());
            $this->assertArrayNotHasKey('password', $request->data());

            return true;
        });
    }

    #[DataProvider('missingPasswordGrantConfiguration')]
    public function test_missing_password_grant_configuration_fails_before_http(string $key): void
    {
        config()->set("sep-pcpos.{$key}", null);
        Http::fake();

        try {
            $this->client()->passwordGrant();
            $this->fail('An authentication configuration exception was not thrown.');
        } catch (AuthenticationConfigurationException $exception) {
            $this->assertStringContainsString($key, $exception->getMessage());
            $this->assertStringNotContainsString('body-secret', $exception->getMessage());
        }

        Http::assertNothingSent();
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function missingPasswordGrantConfiguration(): iterable
    {
        yield 'identity URL' => ['identity_url'];
        yield 'username' => ['credentials.username'];
        yield 'password' => ['credentials.password'];
        yield 'scope' => ['scope'];
    }

    public function test_disabled_package_fails_before_http(): void
    {
        config()->set('sep-pcpos.enabled', false);
        Http::fake();

        try {
            $this->client()->passwordGrant();
            $this->fail('An authentication configuration exception was not thrown.');
        } catch (AuthenticationConfigurationException $exception) {
            $this->assertStringContainsString('disabled', $exception->getMessage());
        }

        Http::assertNothingSent();
    }

    #[DataProvider('partialBasicAuthentication')]
    public function test_partial_basic_auth_fails_before_http(?string $username, ?string $password): void
    {
        config()->set('sep-pcpos.basic_auth.username', $username);
        config()->set('sep-pcpos.basic_auth.password', $password);
        Http::fake();

        try {
            $this->client()->passwordGrant();
            $this->fail('An authentication configuration exception was not thrown.');
        } catch (AuthenticationConfigurationException $exception) {
            $this->assertStringContainsString('both basic_auth.username and basic_auth.password', $exception->getMessage());
            $this->assertStringNotContainsString('basic-secret', $exception->getMessage());
        }

        Http::assertNothingSent();
    }

    /**
     * @return iterable<string, array{?string, ?string}>
     */
    public static function partialBasicAuthentication(): iterable
    {
        yield 'username only' => ['basic-user', null];
        yield 'password only' => [null, 'basic-secret'];
    }

    public function test_integer_string_expiry_and_optional_refresh_token_are_accepted(): void
    {
        Http::fake([self::IDENTITY_URL => Http::response([
            'access_token' => 'test-access-token',
            'token_type' => 'Bearer',
            'expires_in' => '003600',
            'refresh_token' => 'test-refresh-token',
        ])]);

        $response = $this->client()->passwordGrant();

        $this->assertSame(3600, $response->expiresIn());
        $this->assertSame('test-refresh-token', $response->refreshToken());
    }

    /** @param array<array-key, mixed> $payload */
    #[DataProvider('invalidSuccessfulPayloads')]
    public function test_invalid_successful_payloads_are_rejected(array $payload): void
    {
        Http::fake([self::IDENTITY_URL => Http::response($payload)]);

        $this->expectException(AuthenticationException::class);
        $this->expectExceptionMessage('invalid token response');

        $this->client()->passwordGrant();
    }

    /**
     * @return iterable<string, array{array<array-key, mixed>}>
     */
    public static function invalidSuccessfulPayloads(): iterable
    {
        $valid = [
            'access_token' => 'test-access-token',
            'token_type' => 'Bearer',
            'expires_in' => 3600,
        ];

        yield 'missing access token' => [[...$valid, 'access_token' => null]];
        yield 'blank access token' => [[...$valid, 'access_token' => '   ']];
        yield 'array access token' => [[...$valid, 'access_token' => ['secret']]];
        yield 'missing token type' => [[...$valid, 'token_type' => null]];
        yield 'missing expiry' => [[...$valid, 'expires_in' => null]];
        yield 'zero expiry' => [[...$valid, 'expires_in' => 0]];
        yield 'negative expiry' => [[...$valid, 'expires_in' => -1]];
        yield 'decimal expiry' => [[...$valid, 'expires_in' => 10.5]];
        yield 'scientific expiry' => [[...$valid, 'expires_in' => '1e3']];
        yield 'blank refresh token' => [[...$valid, 'refresh_token' => '   ']];
        yield 'unexpected payload' => [['status' => 'ok']];
    }

    #[DataProvider('invalidRawResponses')]
    public function test_malformed_or_html_success_responses_are_rejected(string $body, string $contentType): void
    {
        Http::fake([self::IDENTITY_URL => Http::response($body, 200, ['Content-Type' => $contentType])]);

        $this->expectException(AuthenticationException::class);
        $this->expectExceptionMessage('invalid token response');

        $this->client()->passwordGrant();
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function invalidRawResponses(): iterable
    {
        yield 'malformed JSON' => ['{"access_token":', 'application/json'];
        yield 'HTML' => ['<html>service unavailable</html>', 'text/html'];
    }

    #[DataProvider('httpFailures')]
    public function test_http_failures_are_sanitized(int $status): void
    {
        Http::fake([self::IDENTITY_URL => Http::response([
            'error' => 'invalid_client',
            'error_description' => 'body-secret test-access-token test-refresh-token',
        ], $status)]);

        try {
            $this->client()->passwordGrant();
            $this->fail('An authentication exception was not thrown.');
        } catch (AuthenticationException $exception) {
            $this->assertSame('invalid_client', $exception->oauthError());
            $this->assertStringContainsString('invalid_client', $exception->getMessage());
            $this->assertStringNotContainsString('body-secret', $exception->getMessage());
            $this->assertStringNotContainsString('test-access-token', $exception->getMessage());
            $this->assertStringNotContainsString('test-refresh-token', $exception->getMessage());
        }
    }

    /**
     * @return iterable<string, array{int}>
     */
    public static function httpFailures(): iterable
    {
        yield '400' => [400];
        yield '401' => [401];
        yield '403' => [403];
        yield '429' => [429];
        yield '500' => [500];
        yield '503' => [503];
    }

    public function test_invalid_grant_on_refresh_uses_specific_exception(): void
    {
        Http::fake([self::IDENTITY_URL => Http::response(['error' => 'invalid_grant'], 400)]);

        $this->expectException(InvalidRefreshTokenException::class);

        $this->client()->refreshGrant('test-refresh-token');
    }

    public function test_invalid_grant_on_server_error_is_not_safe_fallback_signal(): void
    {
        Http::fake([self::IDENTITY_URL => Http::response(['error' => 'invalid_grant'], 503)]);

        try {
            $this->client()->refreshGrant('test-refresh-token');
            $this->fail('An authentication exception was not thrown.');
        } catch (AuthenticationException $exception) {
            $this->assertNotInstanceOf(InvalidRefreshTokenException::class, $exception);
        }
    }

    public function test_connection_exception_is_wrapped_and_preserved(): void
    {
        Http::fake(fn () => throw new ConnectionException('synthetic transport failure'));

        try {
            $this->client()->passwordGrant();
            $this->fail('An authentication exception was not thrown.');
        } catch (AuthenticationException $exception) {
            $this->assertSame('Unable to connect to the SEP PC-POS identity service.', $exception->getMessage());
            $this->assertInstanceOf(ConnectionException::class, $exception->getPrevious());
            $this->assertStringNotContainsString('body-secret', $exception->getMessage());
        }
    }

    /** @return array{access_token: string, token_type: string, expires_in: int, refresh_token?: string} */
    private function validPayload(?string $refreshToken = null): array
    {
        $payload = [
            'access_token' => 'test-access-token',
            'token_type' => 'Bearer',
            'expires_in' => 3600,
        ];

        if ($refreshToken !== null) {
            $payload['refresh_token'] = $refreshToken;
        }

        return $payload;
    }

    private function client(): TokenClient
    {
        $client = $this->app?->make(TokenClient::class);

        $this->assertInstanceOf(IdentityServerTokenClient::class, $client);

        return $client;
    }

    private function httpFactory(): Factory
    {
        $factory = $this->app?->make(Factory::class);

        $this->assertInstanceOf(Factory::class, $factory);

        return $factory;
    }
}
