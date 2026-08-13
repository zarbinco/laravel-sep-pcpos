<?php

declare(strict_types=1);

namespace Zarbinco\LaravelSepPcpos\Http;

use GuzzleHttp\Exception\InvalidArgumentException as GuzzleInvalidArgumentException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use InvalidArgumentException;
use JsonException;
use stdClass;
use ValueError;
use Zarbinco\LaravelSepPcpos\Auth\AccessToken;
use Zarbinco\LaravelSepPcpos\Contracts\PcPosConfiguration;
use Zarbinco\LaravelSepPcpos\Contracts\PcPosTransport;
use Zarbinco\LaravelSepPcpos\Contracts\TokenProvider;
use Zarbinco\LaravelSepPcpos\Exceptions\ApiHttpException;
use Zarbinco\LaravelSepPcpos\Exceptions\MalformedResponseException;
use Zarbinco\LaravelSepPcpos\Exceptions\RemoteValidationException;
use Zarbinco\LaravelSepPcpos\Exceptions\TransportConfigurationException;
use Zarbinco\LaravelSepPcpos\Exceptions\TransportException;

final class LaravelPcPosTransport implements PcPosTransport
{
    public function __construct(
        private readonly Factory $http,
        private readonly PcPosConfiguration $configuration,
        private readonly TokenProvider $tokenProvider,
    ) {}

    /**
     * @param  array<string, mixed>|null  $payload
     */
    public function post(string $endpoint, ?array $payload = null): ResponseEnvelope
    {
        $url = $this->requestUrl($endpoint);
        $request = $this->pendingRequest($this->tokenProvider->token());

        try {
            $response = $payload === null
                ? $request->send('POST', $url)
                : $request->asJson()->post($url, $payload);
        } catch (ConnectionException $exception) {
            throw new TransportException(
                'Unable to communicate with the SEP PC-POS API.',
                previous: $exception,
            );
        } catch (GuzzleInvalidArgumentException $exception) {
            throw new TransportConfigurationException(
                'SEP PC-POS API request could not be prepared.',
                previous: $exception,
            );
        }

        return $this->parseResponse($response);
    }

    private function requestUrl(string $endpoint): string
    {
        $endpoint = $this->validatedEndpoint($endpoint);

        try {
            if (! $this->configuration->enabled()) {
                throw new TransportConfigurationException('SEP PC-POS API transport is disabled.');
            }

            $baseUrl = $this->configuration->apiUrl();
        } catch (TransportConfigurationException $exception) {
            throw $exception;
        } catch (InvalidArgumentException $exception) {
            throw new TransportConfigurationException(
                'SEP PC-POS API transport configuration is invalid.',
                previous: $exception,
            );
        }

        if ($baseUrl === null) {
            throw new TransportConfigurationException('SEP PC-POS API transport requires api_url.');
        }

        $this->validateBaseUrl($baseUrl);

        return rtrim($baseUrl, '/').'/'.ltrim($endpoint, '/');
    }

    private function validatedEndpoint(string $endpoint): string
    {
        if (preg_match('/[\x00-\x1F\x7F]/', $endpoint) === 1) {
            throw new TransportConfigurationException('SEP PC-POS API endpoint is invalid.');
        }

        $endpoint = trim($endpoint);

        if ($endpoint === ''
            || str_starts_with($endpoint, '//')
            || preg_match('/\A[A-Za-z][A-Za-z0-9+.-]*:/', $endpoint) === 1
            || str_contains($endpoint, '\\')) {
            throw new TransportConfigurationException('SEP PC-POS API endpoint is invalid.');
        }

        $path = explode('#', explode('?', $endpoint, 2)[0], 2)[0];

        if (trim($path, '/') === '') {
            throw new TransportConfigurationException('SEP PC-POS API endpoint is invalid.');
        }

        foreach (explode('/', $path) as $segment) {
            if ($segment === '..' || rawurldecode($segment) === '..') {
                throw new TransportConfigurationException('SEP PC-POS API endpoint is invalid.');
            }
        }

        return $endpoint;
    }

    private function validateBaseUrl(string $baseUrl): void
    {
        if (preg_match('/[\x00-\x1F\x7F]/', $baseUrl) === 1
            || filter_var($baseUrl, FILTER_VALIDATE_URL) === false) {
            throw new TransportConfigurationException('SEP PC-POS API base URL is invalid.');
        }

        try {
            $parts = parse_url($baseUrl);
        } catch (ValueError) {
            throw new TransportConfigurationException('SEP PC-POS API base URL is invalid.');
        }

        if (! is_array($parts)
            || ! isset($parts['scheme'], $parts['host'])
            || ! in_array(strtolower($parts['scheme']), ['http', 'https'], true)
            || $parts['host'] === ''
            || isset($parts['user'])
            || isset($parts['pass'])
            || isset($parts['query'])
            || isset($parts['fragment'])) {
            throw new TransportConfigurationException('SEP PC-POS API base URL is invalid.');
        }
    }

    private function pendingRequest(AccessToken $token): PendingRequest
    {
        $this->validateToken($token);

        try {
            $verify = $this->configuration->verifyTls()
                ? ($this->configuration->caBundle() ?? true)
                : false;

            return $this->http
                ->acceptJson()
                ->connectTimeout($this->configuration->connectTimeout())
                ->timeout($this->configuration->requestTimeout())
                ->withOptions(['verify' => $verify])
                ->withHeaders(['Authorization' => $token->type().' '.$token->value()]);
        } catch (InvalidArgumentException $exception) {
            throw new TransportConfigurationException(
                'SEP PC-POS API transport configuration is invalid.',
                previous: $exception,
            );
        }
    }

    private function validateToken(AccessToken $token): void
    {
        if (preg_match('/\A[A-Za-z][A-Za-z0-9+.-]*\z/D', $token->type()) !== 1
            || preg_match('/[\x00-\x1F\x7F]/', $token->value()) === 1) {
            throw new TransportConfigurationException('SEP PC-POS authentication metadata is unsafe.');
        }
    }

    private function parseResponse(Response $response): ResponseEnvelope
    {
        if (! $response->successful()) {
            if ($response->status() === 400) {
                $errors = $this->modelStateErrors($response->body());

                if ($errors !== null) {
                    throw new RemoteValidationException($errors);
                }
            }

            throw new ApiHttpException($response->status());
        }

        $payload = $this->decodeObject($response->body());

        if (! property_exists($payload, 'IsSuccess')
            || ! property_exists($payload, 'ErrorCode')
            || ! property_exists($payload, 'ErrorDescription')
            || ! property_exists($payload, 'Data')
            || ! is_bool($payload->IsSuccess)
            || ! is_int($payload->ErrorCode)
            || (! is_string($payload->ErrorDescription) && $payload->ErrorDescription !== null)
            || (! $payload->Data instanceof stdClass && $payload->Data !== null)) {
            throw new MalformedResponseException;
        }

        return new ResponseEnvelope(
            isSuccess: $payload->IsSuccess,
            errorCode: $payload->ErrorCode,
            errorDescription: $payload->ErrorDescription,
            data: $payload->Data instanceof stdClass ? $this->objectToArray($payload->Data) : null,
        );
    }

    private function decodeObject(string $body): stdClass
    {
        try {
            $decoded = json_decode($body, flags: JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            throw new MalformedResponseException;
        }

        if (! $decoded instanceof stdClass) {
            throw new MalformedResponseException;
        }

        return $decoded;
    }

    /**
     * @return array<string, list<string>>|null
     */
    private function modelStateErrors(string $body): ?array
    {
        try {
            $payload = json_decode($body, flags: JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            return null;
        }

        if (! $payload instanceof stdClass
            || ! property_exists($payload, 'Message')
            || ! is_string($payload->Message)
            || trim($payload->Message) === ''
            || ! property_exists($payload, 'ModelState')
            || ! $payload->ModelState instanceof stdClass) {
            return null;
        }

        $errors = [];

        foreach (get_object_vars($payload->ModelState) as $field => $messages) {
            if (trim($field) === '' || ! is_array($messages) || ! array_is_list($messages)) {
                return null;
            }

            foreach ($messages as $message) {
                if (! is_string($message)) {
                    return null;
                }
            }

            $errors[$field] = $messages;
        }

        return $errors;
    }

    /**
     * @return array<string, mixed>
     */
    private function objectToArray(stdClass $object): array
    {
        $result = [];

        foreach (get_object_vars($object) as $key => $value) {
            $result[$key] = $this->normalizeJsonValue($value);
        }

        return $result;
    }

    private function normalizeJsonValue(mixed $value): mixed
    {
        if ($value instanceof stdClass) {
            return $this->objectToArray($value);
        }

        if (is_array($value)) {
            return array_map(fn (mixed $item): mixed => $this->normalizeJsonValue($item), $value);
        }

        return $value;
    }
}
