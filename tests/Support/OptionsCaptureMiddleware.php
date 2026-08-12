<?php

declare(strict_types=1);

namespace Zarbinco\LaravelSepPcpos\Tests\Support;

use Closure;
use GuzzleHttp\Promise\PromiseInterface;
use Psr\Http\Message\RequestInterface;
use RuntimeException;

final class OptionsCaptureMiddleware
{
    /** @var array<string, mixed> */
    public array $options = [];

    public function __invoke(callable $handler): Closure
    {
        return function (RequestInterface $request, array $options) use ($handler): PromiseInterface {
            $this->options = $options;
            $response = $handler($request, $options);

            if (! $response instanceof PromiseInterface) {
                throw new RuntimeException('The HTTP handler did not return a promise.');
            }

            return $response;
        };
    }
}
