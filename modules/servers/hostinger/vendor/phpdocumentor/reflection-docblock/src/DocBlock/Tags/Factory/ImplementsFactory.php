<?php

declare (strict_types=1);
namespace HostingerWhmcsVendor\phpDocumentor\Reflection\DocBlock\Tags\Factory;

use HostingerWhmcsVendor\phpDocumentor\Reflection\DocBlock\DescriptionFactory;
use HostingerWhmcsVendor\phpDocumentor\Reflection\DocBlock\Tag;
use HostingerWhmcsVendor\phpDocumentor\Reflection\DocBlock\Tags\Implements_;
use HostingerWhmcsVendor\phpDocumentor\Reflection\TypeResolver;
use HostingerWhmcsVendor\phpDocumentor\Reflection\Types\Context;
use HostingerWhmcsVendor\PHPStan\PhpDocParser\Ast\PhpDoc\ImplementsTagValueNode;
use HostingerWhmcsVendor\PHPStan\PhpDocParser\Ast\PhpDoc\PhpDocTagNode;
use HostingerWhmcsVendor\Webmozart\Assert\Assert;
use function is_string;
/**
 * @internal This class is not part of the BC promise of this library.
 */
final class ImplementsFactory implements PHPStanFactory
{
    private DescriptionFactory $descriptionFactory;
    private TypeResolver $typeResolver;
    public function __construct(TypeResolver $typeResolver, DescriptionFactory $descriptionFactory)
    {
        $this->descriptionFactory = $descriptionFactory;
        $this->typeResolver = $typeResolver;
    }
    public function supports(PhpDocTagNode $node, Context $context): bool
    {
        return $node->value instanceof ImplementsTagValueNode && $node->name === '@implements';
    }
    public function create(PhpDocTagNode $node, Context $context): Tag
    {
        $tagValue = $node->value;
        Assert::isInstanceOf($tagValue, ImplementsTagValueNode::class);
        $description = $tagValue->getAttribute('description');
        if (is_string($description) === \false) {
            $description = $tagValue->description;
        }
        return new Implements_($this->typeResolver->createType($tagValue->type, $context), $this->descriptionFactory->create($description, $context));
    }
}
