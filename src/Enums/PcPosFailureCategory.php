<?php

declare(strict_types=1);

namespace Zarbinco\LaravelSepPcpos\Enums;

use Throwable;
use Zarbinco\LaravelSepPcpos\Exceptions\ApiHttpException;
use Zarbinco\LaravelSepPcpos\Exceptions\AuthenticationException;
use Zarbinco\LaravelSepPcpos\Exceptions\MalformedResponseException;
use Zarbinco\LaravelSepPcpos\Exceptions\RemoteServiceException;
use Zarbinco\LaravelSepPcpos\Exceptions\RemoteValidationException;
use Zarbinco\LaravelSepPcpos\Exceptions\TransportConfigurationException;
use Zarbinco\LaravelSepPcpos\Exceptions\TransportException;
use Zarbinco\LaravelSepPcpos\Exceptions\UnexpectedResponseDataException;

enum PcPosFailureCategory: string
{
    case Authentication = 'authentication';
    case Configuration = 'configuration';
    case Transport = 'transport';
    case Http = 'http';
    case RemoteValidation = 'remote_validation';
    case RemoteService = 'remote_service';
    case MalformedResponse = 'malformed_response';
    case UnexpectedResponseData = 'unexpected_response_data';
    case Other = 'other';

    public static function fromThrowable(Throwable $exception): self
    {
        return match (true) {
            $exception instanceof RemoteValidationException => self::RemoteValidation,
            $exception instanceof AuthenticationException => self::Authentication,
            $exception instanceof TransportConfigurationException => self::Configuration,
            $exception instanceof TransportException => self::Transport,
            $exception instanceof ApiHttpException => self::Http,
            $exception instanceof RemoteServiceException => self::RemoteService,
            $exception instanceof MalformedResponseException => self::MalformedResponse,
            $exception instanceof UnexpectedResponseDataException => self::UnexpectedResponseData,
            default => self::Other,
        };
    }
}
