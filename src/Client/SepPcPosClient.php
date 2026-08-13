<?php

declare(strict_types=1);

namespace Zarbinco\LaravelSepPcpos\Client;

use InvalidArgumentException;
use Zarbinco\LaravelSepPcpos\Contracts\PcPosClient;
use Zarbinco\LaravelSepPcpos\Contracts\PcPosTransport;
use Zarbinco\LaravelSepPcpos\Data\PurchaseRequest;
use Zarbinco\LaravelSepPcpos\Data\PurchaseResult;
use Zarbinco\LaravelSepPcpos\Exceptions\RemoteServiceException;
use Zarbinco\LaravelSepPcpos\Exceptions\UnexpectedResponseDataException;
use Zarbinco\LaravelSepPcpos\Http\ResponseEnvelope;
use Zarbinco\LaravelSepPcpos\ValueObjects\Identifier;
use Zarbinco\LaravelSepPcpos\ValueObjects\Rrn;

final class SepPcPosClient implements PcPosClient
{
    // Spelling matches the provider's published endpoint.
    private const RECEIVE_IDENTIFIER_ENDPOINT = '/v1/PcPosTransaction/ReciveIdentifier';

    private const START_PAYMENT_ENDPOINT = '/v1/PcPosTransaction/StartPayment';

    private const RECEIVE_IDENTIFIER_OPERATION = 'receive_identifier';

    private const PURCHASE_OPERATION = 'purchase';

    public function __construct(private readonly PcPosTransport $transport) {}

    public function receiveIdentifier(): Identifier
    {
        $response = $this->transport->post(self::RECEIVE_IDENTIFIER_ENDPOINT, null);
        $this->ensureServiceSuccess(self::RECEIVE_IDENTIFIER_OPERATION, $response);
        $identifier = $response->data()['Identifier'] ?? null;

        if (! is_string($identifier)) {
            throw new UnexpectedResponseDataException(self::RECEIVE_IDENTIFIER_OPERATION);
        }

        try {
            return Identifier::fromString($identifier);
        } catch (InvalidArgumentException $exception) {
            throw new UnexpectedResponseDataException(
                self::RECEIVE_IDENTIFIER_OPERATION,
                previous: $exception,
            );
        }
    }

    public function purchase(PurchaseRequest $request): PurchaseResult
    {
        $response = $this->transport->post(self::START_PAYMENT_ENDPOINT, $request->toPayload());
        $this->ensureServiceSuccess(self::PURCHASE_OPERATION, $response);
        $rrn = $response->data()['RRN'] ?? null;

        if (! is_string($rrn)) {
            throw new UnexpectedResponseDataException(self::PURCHASE_OPERATION);
        }

        try {
            return new PurchaseResult($request->identifier(), Rrn::fromString($rrn));
        } catch (InvalidArgumentException $exception) {
            throw new UnexpectedResponseDataException(
                self::PURCHASE_OPERATION,
                previous: $exception,
            );
        }
    }

    private function ensureServiceSuccess(string $operation, ResponseEnvelope $response): void
    {
        if ($response->failed()) {
            throw new RemoteServiceException(
                errorCode: $response->errorCode(),
                errorDescription: $response->errorDescription(),
                operation: $operation,
            );
        }
    }
}
