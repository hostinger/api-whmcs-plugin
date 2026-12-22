<?php

declare (strict_types=1);
namespace HostingerWhmcsVendor\PHPStan\PhpDocParser\Ast\NodeVisitor;

use HostingerWhmcsVendor\PHPStan\PhpDocParser\Ast\AbstractNodeVisitor;
use HostingerWhmcsVendor\PHPStan\PhpDocParser\Ast\Attribute;
use HostingerWhmcsVendor\PHPStan\PhpDocParser\Ast\Node;
final class CloningVisitor extends AbstractNodeVisitor
{
    public function enterNode(Node $originalNode): Node
    {
        $node = clone $originalNode;
        $node->setAttribute(Attribute::ORIGINAL_NODE, $originalNode);
        return $node;
    }
}
