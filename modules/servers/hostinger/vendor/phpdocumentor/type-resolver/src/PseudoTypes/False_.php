<?php

declare (strict_types=1);
/**
 * This file is part of phpDocumentor.
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 *
 * @link https://phpdoc.org
 */
namespace HostingerWhmcsVendor\phpDocumentor\Reflection\PseudoTypes;

use HostingerWhmcsVendor\phpDocumentor\Reflection\PseudoType;
use HostingerWhmcsVendor\phpDocumentor\Reflection\Type;
use HostingerWhmcsVendor\phpDocumentor\Reflection\Types\Boolean;
/**
 * Value Object representing the PseudoType 'False', which is a Boolean type.
 *
 * @psalm-immutable
 */
final class False_ extends Boolean implements PseudoType
{
    public function underlyingType(): Type
    {
        return new Boolean();
    }
    public function __toString(): string
    {
        return 'false';
    }
}
