<?php

declare (strict_types=1);
namespace HostingerWhmcsVendor\phpDocumentor\Reflection\DocBlock\Tags\Factory;

use HostingerWhmcsVendor\phpDocumentor\Reflection\DocBlock\Tag;
use HostingerWhmcsVendor\phpDocumentor\Reflection\Types\Context;
use HostingerWhmcsVendor\PHPStan\PhpDocParser\Ast\PhpDoc\PhpDocTagNode;
interface PHPStanFactory
{
    public function create(PhpDocTagNode $node, Context $context): Tag;
    public function supports(PhpDocTagNode $node, Context $context): bool;
}
