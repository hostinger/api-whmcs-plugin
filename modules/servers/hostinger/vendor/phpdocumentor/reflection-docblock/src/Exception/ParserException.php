<?php

declare (strict_types=1);
namespace HostingerWhmcsVendor\phpDocumentor\Reflection\Exception;

use InvalidArgumentException;
final class ParserException extends InvalidArgumentException implements ReflectionDocblockException
{
    public static function from(\HostingerWhmcsVendor\PHPStan\PhpDocParser\Parser\ParserException $exception): self
    {
        return new self('Failed to parse docblock: ' . $exception->getMessage(), 0, $exception);
    }
}
