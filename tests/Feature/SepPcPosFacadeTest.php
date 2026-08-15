<?php

declare(strict_types=1);

namespace Zarbinco\LaravelSepPcpos\Tests\Feature;

use Zarbinco\LaravelSepPcpos\Contracts\PcPosClient;
use Zarbinco\LaravelSepPcpos\Data\InquiryRequest;
use Zarbinco\LaravelSepPcpos\Data\InquiryResult;
use Zarbinco\LaravelSepPcpos\Data\PurchaseRequest;
use Zarbinco\LaravelSepPcpos\Data\PurchaseResult;
use Zarbinco\LaravelSepPcpos\Facades\SepPcPos;
use Zarbinco\LaravelSepPcpos\Tests\TestCase;
use Zarbinco\LaravelSepPcpos\ValueObjects\Amount;
use Zarbinco\LaravelSepPcpos\ValueObjects\Identifier;
use Zarbinco\LaravelSepPcpos\ValueObjects\Rrn;
use Zarbinco\LaravelSepPcpos\ValueObjects\SwitchResponseCode;
use Zarbinco\LaravelSepPcpos\ValueObjects\TerminalId;

final class SepPcPosFacadeTest extends TestCase
{
    protected function tearDown(): void
    {
        SepPcPos::clearResolvedInstance(PcPosClient::class);

        parent::tearDown();
    }

    public function test_facade_resolves_the_same_pc_pos_client_singleton(): void
    {
        $client = $this->app?->make(PcPosClient::class);

        $this->assertSame($client, SepPcPos::getFacadeRoot());
    }

    public function test_facade_forwards_representative_operations_exactly(): void
    {
        $identifier = Identifier::fromString('test-identifier');
        $terminal = TerminalId::fromString('test-terminal');
        $purchaseRequest = new PurchaseRequest($terminal, Amount::fromString('1'), $identifier);
        $purchaseResult = new PurchaseResult($identifier, Rrn::fromString('001234567890'));
        $inquiryRequest = new InquiryRequest($terminal, $identifier);
        $inquiryResult = new InquiryResult($identifier, $terminal, SwitchResponseCode::fromString('0'));
        $client = $this->createMock(PcPosClient::class);
        $client->expects($this->once())->method('receiveIdentifier')->willReturn($identifier);
        $client->expects($this->once())->method('purchase')->with($this->identicalTo($purchaseRequest))->willReturn($purchaseResult);
        $client->expects($this->once())->method('inquiry')->with($this->identicalTo($inquiryRequest))->willReturn($inquiryResult);
        $this->app?->instance(PcPosClient::class, $client);
        SepPcPos::clearResolvedInstance(PcPosClient::class);

        $this->assertSame($identifier, SepPcPos::receiveIdentifier());
        $this->assertSame($purchaseResult, SepPcPos::purchase($purchaseRequest));
        $this->assertSame($inquiryResult, SepPcPos::inquiry($inquiryRequest));
    }
}
