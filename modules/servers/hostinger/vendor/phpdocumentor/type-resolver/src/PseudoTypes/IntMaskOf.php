<?php

/*
 * This file is part of phpDocumentor.
 *
 *  For the full copyright and license information, please view the LICENSE
 *  file that was distributed with this source code.
 *
 *  @link      http://phpdoc.org
 *
 */
declare (strict_types=1);
namespace HostingerWhmcsVendor\phpDocumentor\Reflection\PseudoTypes;

use HostingerWhmcsVendor\phpDocumentor\Reflection\PseudoType;
use HostingerWhmcsVendor\phpDocumentor\Reflection\Type;
use HostingerWhmcsVendor\phpDocumentor\Reflection\Types\Integer;
/**
 * Value Object representing the `int-mask-of` type.
 *
 * @psalm-immutable
 */
final class IntMaskOf extends Integer implements PseudoType
{
    /** @var Type */
    private $type;
    public function __construct(Type $type)
    {
        $this->type = $type;
    }
    public function getType(): Type
    {
        return $this->type;
    }
    public function underlyingType(): Type
    {
        return new Integer();
    }
    public function __toString(): string
    {
        return 'int-mask-of<' . $this->type . '>';
    }
}
