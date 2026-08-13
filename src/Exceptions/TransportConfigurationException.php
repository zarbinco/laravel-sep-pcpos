<?php

declare(strict_types=1);

namespace Zarbinco\LaravelSepPcpos\Exceptions;

/** The main API request was not sent because local request preparation failed. */
final class TransportConfigurationException extends PcPosException {}
