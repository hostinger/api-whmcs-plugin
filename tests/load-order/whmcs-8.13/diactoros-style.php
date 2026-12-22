<?php

/**
 * A PSR-7 response and stream with the exact method signatures of the
 * Laminas Diactoros that WHMCS 8.13 bundles (untyped parameters, typed
 * returns, against the untyped psr/http-message 1.0.1 interfaces). This fixture's classmap loads
 * them after the module's autoloader is registered, so they fail with a fatal
 * error if the Psr\Http\Message interfaces it serves are incompatible.
 */

declare(strict_types=1);

namespace LoadOrderFixture\Diactoros;

use Psr\Http\Message\MessageInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\StreamInterface;

final class Stream implements StreamInterface
{
    public function __construct($stream, string $mode = 'r')
    {
    }

    public function __toString(): string
    {
        return '';
    }

    public function close(): void
    {
    }

    public function detach()
    {
        return null;
    }

    public function attach($resource, string $mode = 'r'): void
    {
    }

    public function getSize(): ?int
    {
        return 0;
    }

    public function tell(): int
    {
        return 0;
    }

    public function eof(): bool
    {
        return false;
    }

    public function isSeekable(): bool
    {
        return false;
    }

    public function seek($offset, $whence = SEEK_SET): void
    {
    }

    public function rewind(): void
    {
    }

    public function isWritable(): bool
    {
        return false;
    }

    public function write($string): int
    {
        return 0;
    }

    public function isReadable(): bool
    {
        return false;
    }

    public function read($length): string
    {
        return '';
    }

    public function getContents(): string
    {
        return '';
    }

    public function getMetadata($key = null)
    {
        return null;
    }
}

final class Response implements ResponseInterface
{
    private array $headers = [];
    private string $protocol = '1.1';
    private string $reasonPhrase = '';
    private StreamInterface $stream;
    private int $statusCode;

    public function __construct($body = 'php://memory', int $status = 200, array $headers = [])
    {
        $this->stream = new Stream($body, 'wb+');
        $this->statusCode = $status;
        foreach ($headers as $name => $value) {
            $this->headers[strtolower($name)] = (array) $value;
        }
    }

    public function getStatusCode(): int
    {
        return $this->statusCode;
    }

    public function getReasonPhrase(): string
    {
        return $this->reasonPhrase;
    }

    public function withStatus($code, $reasonPhrase = ''): Response
    {
        $new = clone $this;
        $new->statusCode = $code;
        $new->reasonPhrase = $reasonPhrase;

        return $new;
    }

    public function getProtocolVersion(): string
    {
        return $this->protocol;
    }

    public function withProtocolVersion($version): MessageInterface
    {
        $new = clone $this;
        $new->protocol = $version;

        return $new;
    }

    public function getHeaders(): array
    {
        return $this->headers;
    }

    public function hasHeader($name): bool
    {
        return isset($this->headers[strtolower($name)]);
    }

    public function getHeader($name): array
    {
        return $this->headers[strtolower($name)] ?? [];
    }

    public function getHeaderLine($name): string
    {
        return implode(',', $this->getHeader($name));
    }

    public function withHeader($name, $value): MessageInterface
    {
        $new = clone $this;
        $new->headers[strtolower($name)] = (array) $value;

        return $new;
    }

    public function withAddedHeader($name, $value): MessageInterface
    {
        $new = clone $this;
        $new->headers[strtolower($name)] = array_merge($this->getHeader($name), (array) $value);

        return $new;
    }

    public function withoutHeader($name): MessageInterface
    {
        $new = clone $this;
        unset($new->headers[strtolower($name)]);

        return $new;
    }

    public function getBody(): StreamInterface
    {
        return $this->stream;
    }

    public function withBody(StreamInterface $body): MessageInterface
    {
        $new = clone $this;
        $new->stream = $body;

        return $new;
    }
}
