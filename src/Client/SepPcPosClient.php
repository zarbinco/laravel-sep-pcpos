<?php

declare(strict_types=1);

namespace Zarbinco\LaravelSepPcpos\Client;

use InvalidArgumentException;
use Zarbinco\LaravelSepPcpos\Contracts\PcPosClient;
use Zarbinco\LaravelSepPcpos\Contracts\PcPosTransport;
use Zarbinco\LaravelSepPcpos\Data\IbanSharePurchaseRequest;
use Zarbinco\LaravelSepPcpos\Data\InquiryRequest;
use Zarbinco\LaravelSepPcpos\Data\InquiryResult;
use Zarbinco\LaravelSepPcpos\Data\PendingCancellationRequest;
use Zarbinco\LaravelSepPcpos\Data\PurchaseRequest;
use Zarbinco\LaravelSepPcpos\Data\PurchaseResult;
use Zarbinco\LaravelSepPcpos\Data\SharePurchaseRequest;
use Zarbinco\LaravelSepPcpos\Exceptions\RemoteServiceException;
use Zarbinco\LaravelSepPcpos\Exceptions\UnexpectedResponseDataException;
use Zarbinco\LaravelSepPcpos\Http\ResponseEnvelope;
use Zarbinco\LaravelSepPcpos\Serialization\InquiryResultParser;
use Zarbinco\LaravelSepPcpos\ValueObjects\Identifier;
use Zarbinco\LaravelSepPcpos\ValueObjects\Rrn;

final class SepPcPosClient implements PcPosClient
{
    // Spelling matches the provider's published endpoint.
    private const RECEIVE_IDENTIFIER_ENDPOINT = '/v1/PcPosTransaction/ReciveIdentifier';

    private const START_PAYMENT_ENDPOINT = '/v1/PcPosTransaction/StartPayment';

    // Spelling matches the provider's published endpoint.
    private const INQUIRY_ENDPOINT = '/v1/PcPosTransaction/Inquery';

    private const RECEIVE_IDENTIFIER_OPERATION = 'receive_identifier';

    private const PURCHASE_OPERATION = 'purchase';

    private const SHARE_PURCHASE_OPERATION = 'share_purchase';

    private const IBAN_SHARE_PURCHASE_OPERATION = 'iban_share_purchase';

    private const INQUIRY_OPERATION = 'inquiry';

    private const RECONCILE_OPERATION = 'reconcile';

    private const CANCEL_PENDING_OPERATION = 'cancel_pending';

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
        return $this->performPurchase(
            self::PURCHASE_OPERATION,
            $request->identifier(),
            $request->toPayload(),
        );
    }

    public function sharePurchase(SharePurchaseRequest $request): PurchaseResult
    {
        return $this->performPurchase(
            self::SHARE_PURCHASE_OPERATION,
            $request->identifier(),
            $request->toPayload(),
        );
    }

    public function ibanSharePurchase(IbanSharePurchaseRequest $request): PurchaseResult
    {
        return $this->performPurchase(
            self::IBAN_SHARE_PURCHASE_OPERATION,
            $request->identifier(),
            $request->toPayload(),
        );
    }

    public function inquiry(InquiryRequest $request): InquiryResult
    {
        return $this->performInquiry(self::INQUIRY_OPERATION, $request->toPayload());
    }

    public function reconcile(InquiryRequest $request): InquiryResult
    {
        $result = $this->performInquiry(self::RECONCILE_OPERATION, $request->toPayload());

        if (! $result->requiresFollowUpInquiry()) {
            return $result;
        }

        return $this->performInquiry(self::RECONCILE_OPERATION, $request->toPayload());
    }

    public function cancelPending(PendingCancellationRequest $request): InquiryResult
    {
        return $this->performInquiry(self::CANCEL_PENDING_OPERATION, $request->toPayload());
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function performPurchase(string $operation, Identifier $identifier, array $payload): PurchaseResult
    {
        $response = $this->transport->post(self::START_PAYMENT_ENDPOINT, $payload);
        $this->ensureServiceSuccess($operation, $response);
        $rrn = $response->data()['RRN'] ?? null;

        if (! is_string($rrn)) {
            throw new UnexpectedResponseDataException($operation);
        }

        try {
            return new PurchaseResult($identifier, Rrn::fromString($rrn));
        } catch (InvalidArgumentException $exception) {
            throw new UnexpectedResponseDataException(
                $operation,
                previous: $exception,
            );
        }
    }

    /** @param array<string, mixed> $payload */
    private function performInquiry(string $operation, array $payload): InquiryResult
    {
        $response = $this->transport->post(self::INQUIRY_ENDPOINT, $payload);
        $this->ensureServiceSuccess($operation, $response);

        return InquiryResultParser::parse($response->data(), $operation);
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
