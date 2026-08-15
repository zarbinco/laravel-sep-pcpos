<?php

declare(strict_types=1);

namespace Zarbinco\LaravelSepPcpos\Enums;

enum SwitchResponseMeaning: string
{
    case Successful = 'successful';
    case CardSwiped = 'card_swiped';
    case AmountBelowMinimum = 'amount_below_minimum';
    case DeviceCommunicationFailure = 'device_communication_failure';
    case InvalidInformation = 'invalid_information';
    case ZeroDebt = 'zero_debt';
    case InformationRetrievalFailure = 'information_retrieval_failure';
    case OperationUnavailable = 'operation_unavailable';
    case TransactionNotFound = 'transaction_not_found';
    case InvalidTerminal = 'invalid_terminal';
    case ResponseError = 'response_error';
    case InvalidTransaction = 'invalid_transaction';
    case InvalidAmount = 'invalid_amount';
    case InitializationError = 'initialization_error';
    case InvalidResponse = 'invalid_response';
    case TransactionError = 'transaction_error';
    case BillAlreadyPaid = 'bill_already_paid';
    case NotPayable = 'not_payable';
    case InvalidDataFormat = 'invalid_data_format';
    case CardExpired = 'card_expired';
    case SecurityWarning = 'security_warning';
    case PinAttemptsExceeded = 'pin_attempts_exceeded';
    case InsufficientBalance = 'insufficient_balance';
    case InvalidPin = 'invalid_pin';
    case CardholderTransactionNotPermitted = 'cardholder_transaction_not_permitted';
    case TerminalTransactionNotPermitted = 'terminal_transaction_not_permitted';
    case AmountExceedsLimit = 'amount_exceeds_limit';
    case ResponseTimeout = 'response_timeout';
    case InactiveCard = 'inactive_card';
    case IssuerNoResponse = 'issuer_no_response';
    case DifferentAmounts = 'different_amounts';
    case UnknownError = 'unknown_error';
    case CenterCommunicationFailure = 'center_communication_failure';
    case CancelledByUser = 'cancelled_by_user';
    case TerminalResponseTimeout = 'terminal_response_timeout';
    case InvalidAccountStatus = 'invalid_account_status';
}
