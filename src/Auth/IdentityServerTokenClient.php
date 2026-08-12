<?php

declare(strict_types=1);

namespace Zarbinco\LaravelSepPcpos\Auth;

use Closure;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use InvalidArgumentException;
use Zarbinco\LaravelSepPcpos\Contracts\PcPosConfiguration;
use Zarbinco\LaravelSepPcpos\Contracts\TokenClient;
use Zarbinco\LaravelSepPcpos\Exceptions\AuthenticationConfigurationException;
use Zarbinco\LaravelSepPcpos\Exceptions\AuthenticationException;
use Zarbinco\LaravelSepPcpos\Exceptions\InvalidRefreshTokenException;

final class IdentityServerTokenClient implements TokenClient
{
    public function __construct(
        private readonly Factory $http,
        private readonly PcPosConfiguration $configuration,
    ) {}

    public function passwordGrant(): TokenResponse
    {
        [$identityUrl, $basicUsername, $basicPassword] = $this->requestConfiguration();

        $username = $this->requiredConfiguration(
            fn (): ?string => $this->configuration->username(),
            'credentials.username',
        );
        $password = $this->requiredConfiguration(
            fn (): ?string => $this->configuration->password(),
            'credentials.password',
        );
        $scope = $this->requiredConfiguration(
            fn (): ?string => $this->configuration->scope(),
            'scope',
        );

        return $this->send(
            identityUrl: $identityUrl,
            basicUsername: $basicUsername,
            basicPassword: $basicPassword,
            form: [
                'grant_type' => 'password',
                'username' => $username,
                'password' => $password,
                'scope' => $scope,
            ],
            refreshGrant: false,
        );
    }

    public function refreshGrant(string $refreshToken): TokenResponse
    {
        if (trim($refreshToken) === '') {
            throw new InvalidArgumentException('The refresh token must not be empty.');
        }

        [$identityUrl, $basicUsername, $basicPassword] = $this->requestConfiguration();

        $form = [
            'grant_type' => 'refresh_token',
            'refresh_token' => $refreshToken,
        ];

        $scope = $this->optionalConfiguration(fn (): ?string => $this->configuration->scope());

        if ($scope !== null) {
            $form['scope'] = $scope;
        }

        return $this->send(
            identityUrl: $identityUrl,
            basicUsername: $basicUsername,
            basicPassword: $basicPassword,
            form: $form,
            refreshGrant: true,
        );
    }

    /**
     * @return array{string, ?string, ?string}
     */
    private function requestConfiguration(): array
    {
        try {
            if (! $this->configuration->enabled()) {
                throw new AuthenticationConfigurationException('SEP PC-POS authentication is disabled.');
            }

            $identityUrl = $this->required($this->configuration->identityUrl(), 'identity_url');
            $basicUsername = $this->configuration->basicAuthUsername();
            $basicPassword = $this->configuration->basicAuthPassword();
        } catch (AuthenticationConfigurationException $exception) {
            throw $exception;
        } catch (InvalidArgumentException $exception) {
            throw new AuthenticationConfigurationException(
                'SEP PC-POS authentication configuration is invalid.',
                previous: $exception,
            );
        }

        if (($basicUsername === null) !== ($basicPassword === null)) {
            throw new AuthenticationConfigurationException(
                'SEP PC-POS authentication requires both basic_auth.username and basic_auth.password when Basic Authentication is configured.',
            );
        }

        return [$identityUrl, $basicUsername, $basicPassword];
    }

    private function required(?string $value, string $key): string
    {
        if ($value === null) {
            throw new AuthenticationConfigurationException("SEP PC-POS authentication requires {$key}.");
        }

        return $value;
    }

    /** @param Closure(): ?string $resolver */
    private function requiredConfiguration(Closure $resolver, string $key): string
    {
        return $this->required($this->optionalConfiguration($resolver), $key);
    }

    /** @param Closure(): ?string $resolver */
    private function optionalConfiguration(Closure $resolver): ?string
    {
        try {
            return $resolver();
        } catch (InvalidArgumentException $exception) {
            throw new AuthenticationConfigurationException(
                'SEP PC-POS authentication configuration is invalid.',
                previous: $exception,
            );
        }
    }

    /**
     * @param  array<string, string>  $form
     */
    private function send(
        string $identityUrl,
        ?string $basicUsername,
        ?string $basicPassword,
        array $form,
        bool $refreshGrant,
    ): TokenResponse {
        try {
            $response = $this->pendingRequest($basicUsername, $basicPassword)->post($identityUrl, $form);
        } catch (ConnectionException $exception) {
            throw new AuthenticationException(
                'Unable to connect to the SEP PC-POS identity service.',
                previous: $exception,
            );
        }

        return $this->parseResponse($response, $refreshGrant);
    }

    private function pendingRequest(?string $basicUsername, ?string $basicPassword): PendingRequest
    {
        try {
            $verify = $this->configuration->verifyTls()
                ? ($this->configuration->caBundle() ?? true)
                : false;

            $request = $this->http
                ->asForm()
                ->acceptJson()
                ->connectTimeout($this->configuration->connectTimeout())
                ->timeout($this->configuration->requestTimeout())
                ->withOptions(['verify' => $verify]);
        } catch (InvalidArgumentException $exception) {
            throw new AuthenticationConfigurationException(
                'SEP PC-POS authentication configuration is invalid.',
                previous: $exception,
            );
        }

        if ($basicUsername !== null && $basicPassword !== null) {
            $request = $request->withBasicAuth($basicUsername, $basicPassword);
        }

        return $request;
    }

    private function parseResponse(Response $response, bool $refreshGrant): TokenResponse
    {
        $payload = $response->json();

        if (! $response->successful()) {
            $oauthError = $this->oauthError($payload);

            if ($refreshGrant && in_array($response->status(), [400, 401], true) && $oauthError === 'invalid_grant') {
                throw new InvalidRefreshTokenException(
                    'The identity service rejected the refresh token.',
                    $oauthError,
                );
            }

            $message = 'The SEP PC-POS identity service rejected the token request.';

            if ($oauthError !== null) {
                $message .= " OAuth error: {$oauthError}.";
            }

            throw new AuthenticationException($message, $oauthError);
        }

        if (! is_array($payload)) {
            throw new AuthenticationException('The SEP PC-POS identity service returned an invalid token response.');
        }

        return $this->tokenResponse($payload);
    }

    private function oauthError(mixed $payload): ?string
    {
        if (! is_array($payload) || ! isset($payload['error']) || ! is_string($payload['error'])) {
            return null;
        }

        $error = trim($payload['error']);

        return preg_match('/\A[A-Za-z0-9_.-]{1,100}\z/D', $error) === 1 ? $error : null;
    }

    /**
     * @param  array<array-key, mixed>  $payload
     */
    private function tokenResponse(array $payload): TokenResponse
    {
        $accessToken = $this->nonEmptyResponseString($payload, 'access_token');
        $tokenType = $this->nonEmptyResponseString($payload, 'token_type');
        $expiresIn = $this->positiveInteger($payload['expires_in'] ?? null);
        $refreshToken = null;

        if (array_key_exists('refresh_token', $payload) && $payload['refresh_token'] !== null) {
            if (! is_string($payload['refresh_token']) || trim($payload['refresh_token']) === '') {
                throw new AuthenticationException('The SEP PC-POS identity service returned an invalid token response.');
            }

            $refreshToken = trim($payload['refresh_token']);
        }

        try {
            return new TokenResponse($accessToken, $tokenType, $expiresIn, $refreshToken);
        } catch (InvalidArgumentException $exception) {
            throw new AuthenticationException(
                'The SEP PC-POS identity service returned an invalid token response.',
                previous: $exception,
            );
        }
    }

    /**
     * @param  array<array-key, mixed>  $payload
     */
    private function nonEmptyResponseString(array $payload, string $key): string
    {
        $value = $payload[$key] ?? null;

        if (! is_string($value) || trim($value) === '') {
            throw new AuthenticationException('The SEP PC-POS identity service returned an invalid token response.');
        }

        return trim($value);
    }

    private function positiveInteger(mixed $value): int
    {
        if (is_int($value) && $value > 0) {
            return $value;
        }

        if (is_string($value) && preg_match('/\A[0-9]+\z/D', $value) === 1) {
            $normalized = ltrim($value, '0');

            if ($normalized !== '' && $this->fitsInteger($normalized)) {
                return (int) $normalized;
            }
        }

        throw new AuthenticationException('The SEP PC-POS identity service returned an invalid token response.');
    }

    private function fitsInteger(string $value): bool
    {
        $maximum = (string) PHP_INT_MAX;

        return strlen($value) < strlen($maximum)
            || (strlen($value) === strlen($maximum) && strcmp($value, $maximum) <= 0);
    }
}
