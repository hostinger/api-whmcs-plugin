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
use function implode;
/**
 * Value Object representing the `int-mask` type.
 *
 * @psalm-immutable
 */
final class IntMask extends Integer implements PseudoType
{
    /** @var Type[] */
    private $types;
    public function __construct(Type ...$types)
    {
        $this->types = $types;
    }
    /**
     * @return Type[]
     */
    public function getTypes(): array
    {
        return $this->types;
    }
    public function underlyingType(): Type
    {
        return new Integer();
    }
    public function __toString(): string
    {
        return 'int-mask<' . implode(', ', $this->types) . '>';
    }
}
