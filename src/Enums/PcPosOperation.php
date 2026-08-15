<?php

declare(strict_types=1);

namespace Zarbinco\LaravelSepPcpos\Enums;

enum PcPosOperation: string
{
    case ReceiveIdentifier = 'receive_identifier';
    case Purchase = 'purchase';
    case SharePurchase = 'share_purchase';
    case IbanSharePurchase = 'iban_share_purchase';
    case Inquiry = 'inquiry';
    case Reconcile = 'reconcile';
    case CancelPending = 'cancel_pending';
    case BillPayment = 'bill_payment';
    case PurchaseIdPayment = 'purchase_id_payment';
    case PurchaseIdSharePayment = 'purchase_id_share_payment';
}
