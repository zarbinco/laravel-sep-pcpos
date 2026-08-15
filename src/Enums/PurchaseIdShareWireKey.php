<?php

declare(strict_types=1);

namespace Zarbinco\LaravelSepPcpos\Enums;

enum PurchaseIdShareWireKey: string
{
    case PdfParameterTable = 'PurchaseId_Amont_Iban';
    case PdfInstructionNote = 'PurchaseId_Amount_Iban';
    case MerchantSample = 'PurchaseID_Amount_Iban';
}
