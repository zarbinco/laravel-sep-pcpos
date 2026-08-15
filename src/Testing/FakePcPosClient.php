<?php

declare(strict_types=1);

namespace Zarbinco\LaravelSepPcpos\Testing;

use InvalidArgumentException;
use Throwable;
use Zarbinco\LaravelSepPcpos\Contracts\PcPosClient;
use Zarbinco\LaravelSepPcpos\Data\BillPaymentRequest;
use Zarbinco\LaravelSepPcpos\Data\BillPaymentResult;
use Zarbinco\LaravelSepPcpos\Data\IbanSharePurchaseRequest;
use Zarbinco\LaravelSepPcpos\Data\InquiryRequest;
use Zarbinco\LaravelSepPcpos\Data\InquiryResult;
use Zarbinco\LaravelSepPcpos\Data\PendingCancellationRequest;
use Zarbinco\LaravelSepPcpos\Data\PurchaseIdPaymentRequest;
use Zarbinco\LaravelSepPcpos\Data\PurchaseIdSharePaymentRequest;
use Zarbinco\LaravelSepPcpos\Data\PurchaseRequest;
use Zarbinco\LaravelSepPcpos\Data\PurchaseResult;
use Zarbinco\LaravelSepPcpos\Data\SharePurchaseRequest;
use Zarbinco\LaravelSepPcpos\Enums\PcPosOperation;
use Zarbinco\LaravelSepPcpos\Testing\Exceptions\UnconfiguredFakeOperationException;
use Zarbinco\LaravelSepPcpos\ValueObjects\Identifier;

final class FakePcPosClient implements PcPosClient
{
    /** @var list<Identifier|Throwable> */
    private array $receiveIdentifierResponses = [];

    /** @var list<PurchaseResult|Throwable> */
    private array $purchaseResponses = [];

    /** @var list<PurchaseResult|Throwable> */
    private array $sharePurchaseResponses = [];

    /** @var list<PurchaseResult|Throwable> */
    private array $ibanSharePurchaseResponses = [];

    /** @var list<InquiryResult|Throwable> */
    private array $inquiryResponses = [];

    /** @var list<InquiryResult|Throwable> */
    private array $reconcileResponses = [];

    /** @var list<InquiryResult|Throwable> */
    private array $cancelPendingResponses = [];

    /** @var list<BillPaymentResult|Throwable> */
    private array $billPaymentResponses = [];

    /** @var list<PurchaseResult|Throwable> */
    private array $purchaseIdPaymentResponses = [];

    /** @var list<PurchaseResult|Throwable> */
    private array $purchaseIdSharePaymentResponses = [];

    /** @var list<PcPosCall> */
    private array $calls = [];

    public function queueReceiveIdentifier(Identifier|Throwable ...$responses): self
    {
        $this->requireResponses($responses);
        array_push($this->receiveIdentifierResponses, ...$responses);

        return $this;
    }

    public function queuePurchase(PurchaseResult|Throwable ...$responses): self
    {
        $this->requireResponses($responses);
        array_push($this->purchaseResponses, ...$responses);

        return $this;
    }

    public function queueSharePurchase(PurchaseResult|Throwable ...$responses): self
    {
        $this->requireResponses($responses);
        array_push($this->sharePurchaseResponses, ...$responses);

        return $this;
    }

    public function queueIbanSharePurchase(PurchaseResult|Throwable ...$responses): self
    {
        $this->requireResponses($responses);
        array_push($this->ibanSharePurchaseResponses, ...$responses);

        return $this;
    }

    public function queueInquiry(InquiryResult|Throwable ...$responses): self
    {
        $this->requireResponses($responses);
        array_push($this->inquiryResponses, ...$responses);

        return $this;
    }

    public function queueReconcile(InquiryResult|Throwable ...$responses): self
    {
        $this->requireResponses($responses);
        array_push($this->reconcileResponses, ...$responses);

        return $this;
    }

    public function queueCancelPending(InquiryResult|Throwable ...$responses): self
    {
        $this->requireResponses($responses);
        array_push($this->cancelPendingResponses, ...$responses);

        return $this;
    }

    public function queueBillPayment(BillPaymentResult|Throwable ...$responses): self
    {
        $this->requireResponses($responses);
        array_push($this->billPaymentResponses, ...$responses);

        return $this;
    }

    public function queuePurchaseIdPayment(PurchaseResult|Throwable ...$responses): self
    {
        $this->requireResponses($responses);
        array_push($this->purchaseIdPaymentResponses, ...$responses);

        return $this;
    }

    public function queuePurchaseIdSharePayment(PurchaseResult|Throwable ...$responses): self
    {
        $this->requireResponses($responses);
        array_push($this->purchaseIdSharePaymentResponses, ...$responses);

        return $this;
    }

    public function receiveIdentifier(): Identifier
    {
        $this->record(PcPosOperation::ReceiveIdentifier, null);

        return $this->consume(PcPosOperation::ReceiveIdentifier, $this->receiveIdentifierResponses);
    }

    public function purchase(PurchaseRequest $request): PurchaseResult
    {
        $this->record(PcPosOperation::Purchase, $request);

        return $this->consume(PcPosOperation::Purchase, $this->purchaseResponses);
    }

    public function sharePurchase(SharePurchaseRequest $request): PurchaseResult
    {
        $this->record(PcPosOperation::SharePurchase, $request);

        return $this->consume(PcPosOperation::SharePurchase, $this->sharePurchaseResponses);
    }

    public function ibanSharePurchase(IbanSharePurchaseRequest $request): PurchaseResult
    {
        $this->record(PcPosOperation::IbanSharePurchase, $request);

        return $this->consume(PcPosOperation::IbanSharePurchase, $this->ibanSharePurchaseResponses);
    }

    public function inquiry(InquiryRequest $request): InquiryResult
    {
        $this->record(PcPosOperation::Inquiry, $request);

        return $this->consume(PcPosOperation::Inquiry, $this->inquiryResponses);
    }

    public function reconcile(InquiryRequest $request): InquiryResult
    {
        $this->record(PcPosOperation::Reconcile, $request);

        return $this->consume(PcPosOperation::Reconcile, $this->reconcileResponses);
    }

    public function cancelPending(PendingCancellationRequest $request): InquiryResult
    {
        $this->record(PcPosOperation::CancelPending, $request);

        return $this->consume(PcPosOperation::CancelPending, $this->cancelPendingResponses);
    }

    public function billPayment(BillPaymentRequest $request): BillPaymentResult
    {
        $this->record(PcPosOperation::BillPayment, $request);

        return $this->consume(PcPosOperation::BillPayment, $this->billPaymentResponses);
    }

    public function purchaseIdPayment(PurchaseIdPaymentRequest $request): PurchaseResult
    {
        $this->record(PcPosOperation::PurchaseIdPayment, $request);

        return $this->consume(PcPosOperation::PurchaseIdPayment, $this->purchaseIdPaymentResponses);
    }

    public function purchaseIdSharePayment(PurchaseIdSharePaymentRequest $request): PurchaseResult
    {
        $this->record(PcPosOperation::PurchaseIdSharePayment, $request);

        return $this->consume(PcPosOperation::PurchaseIdSharePayment, $this->purchaseIdSharePaymentResponses);
    }

    /** @return list<PcPosCall> */
    public function recordedCalls(): array
    {
        return $this->calls;
    }

    /** @return list<PcPosCall> */
    public function calls(PcPosOperation $operation): array
    {
        return array_values(array_filter(
            $this->calls,
            static fn (PcPosCall $call): bool => $call->operation() === $operation,
        ));
    }

    public function callCount(PcPosOperation $operation): int
    {
        return count($this->calls($operation));
    }

    public function wasCalled(PcPosOperation $operation): bool
    {
        return $this->callCount($operation) > 0;
    }

    public function wasNotCalled(PcPosOperation $operation): bool
    {
        return ! $this->wasCalled($operation);
    }

    public function clearRecordedCalls(): self
    {
        $this->calls = [];

        return $this;
    }

    public function clearResponses(): self
    {
        $this->receiveIdentifierResponses = [];
        $this->purchaseResponses = [];
        $this->sharePurchaseResponses = [];
        $this->ibanSharePurchaseResponses = [];
        $this->inquiryResponses = [];
        $this->reconcileResponses = [];
        $this->cancelPendingResponses = [];
        $this->billPaymentResponses = [];
        $this->purchaseIdPaymentResponses = [];
        $this->purchaseIdSharePaymentResponses = [];

        return $this;
    }

    public function reset(): self
    {
        return $this->clearRecordedCalls()->clearResponses();
    }

    /** @param array<array-key, object> $responses */
    private function requireResponses(array $responses): void
    {
        if ($responses === []) {
            throw new InvalidArgumentException('At least one fake SEP PC-POS response is required.');
        }
    }

    private function record(PcPosOperation $operation, ?object $request): void
    {
        $this->calls[] = new PcPosCall($operation, $request);
    }

    /**
     * @template TResponse of object
     *
     * @param  list<TResponse|Throwable>  $responses
     * @return TResponse
     */
    private function consume(PcPosOperation $operation, array &$responses): object
    {
        if ($responses === []) {
            throw new UnconfiguredFakeOperationException($operation);
        }

        $response = array_shift($responses);

        if ($response instanceof Throwable) {
            throw $response;
        }

        return $response;
    }
}
