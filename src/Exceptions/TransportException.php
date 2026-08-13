<?php

declare(strict_types=1);

namespace Zarbinco\LaravelSepPcpos\Exceptions;

/** Main API communication was attempted, so delivery or the remote result may be uncertain. */
final class TransportException extends PcPosException {}
