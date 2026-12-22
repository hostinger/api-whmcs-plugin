<?php

declare (strict_types=1);
/**
 * This file is part of phpDocumentor.
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 *
 * @link      http://phpdoc.org
 */
namespace HostingerWhmcsVendor\phpDocumentor\Reflection\PseudoTypes;

use HostingerWhmcsVendor\phpDocumentor\Reflection\PseudoType;
use HostingerWhmcsVendor\phpDocumentor\Reflection\Type;
use HostingerWhmcsVendor\phpDocumentor\Reflection\Types\AggregatedType;
use HostingerWhmcsVendor\phpDocumentor\Reflection\Types\Compound;
use HostingerWhmcsVendor\phpDocumentor\Reflection\Types\Integer;
use HostingerWhmcsVendor\phpDocumentor\Reflection\Types\String_;
/**
 * Value Object representing the type `array-key`.
 *
 * @psalm-immutable
 */
class ArrayKey extends AggregatedType implements PseudoType
{
    public function __construct()
    {
        parent::__construct([new String_(), new Integer()], '|');
    }
    public function underlyingType(): Type
    {
        return new Compound([new String_(), new Integer()]);
    }
    public function __toString(): string
    {
        return 'array-key';
    }
}
