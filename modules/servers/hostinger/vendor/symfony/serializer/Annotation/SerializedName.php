<?php

/*
 * This file is part of the Symfony package.
 *
 * (c) Fabien Potencier <fabien@symfony.com>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */
namespace HostingerWhmcsVendor\Symfony\Component\Serializer\Annotation;

class_exists(\HostingerWhmcsVendor\Symfony\Component\Serializer\Attribute\SerializedName::class);
if (\false) {
    /**
     * @deprecated since Symfony 7.4, use {@see \Symfony\Component\Serializer\Attribute\SerializedName} instead
     */
    #[\Attribute(\Attribute::TARGET_METHOD | \Attribute::TARGET_PROPERTY)]
    class SerializedName extends \HostingerWhmcsVendor\Symfony\Component\Serializer\Attribute\SerializedName
    {
    }
}
