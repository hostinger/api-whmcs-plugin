<?php

declare (strict_types=1);
/**
 * This file is part of phpDocumentor.
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 *
 * @link http://phpdoc.org
 */
namespace HostingerWhmcsVendor\phpDocumentor\Reflection\DocBlock\Tags;

use HostingerWhmcsVendor\phpDocumentor\Reflection\DocBlock\Description;
use HostingerWhmcsVendor\phpDocumentor\Reflection\DocBlock\DescriptionFactory;
use HostingerWhmcsVendor\phpDocumentor\Reflection\DocBlock\Tags\Reference\Fqsen as FqsenRef;
use HostingerWhmcsVendor\phpDocumentor\Reflection\DocBlock\Tags\Reference\Reference;
use HostingerWhmcsVendor\phpDocumentor\Reflection\DocBlock\Tags\Reference\Url;
use HostingerWhmcsVendor\phpDocumentor\Reflection\Fqsen;
use HostingerWhmcsVendor\phpDocumentor\Reflection\FqsenResolver;
use HostingerWhmcsVendor\phpDocumentor\Reflection\Types\Context as TypeContext;
use HostingerWhmcsVendor\phpDocumentor\Reflection\Utils;
use HostingerWhmcsVendor\Webmozart\Assert\Assert;
use function array_key_exists;
use function explode;
use function preg_match;
/**
 * Reflection class for an {@}see tag in a Docblock.
 */
final class See extends BaseTag
{
    protected string $name = 'see';
    protected Reference $refers;
    /**
     * Initializes this tag.
     */
    public function __construct(Reference $refers, ?Description $description = null)
    {
        $this->refers = $refers;
        $this->description = $description;
    }
    public static function create(string $body, ?FqsenResolver $typeResolver = null, ?DescriptionFactory $descriptionFactory = null, ?TypeContext $context = null): self
    {
        Assert::notNull($descriptionFactory);
        $parts = Utils::pregSplit('/\s+/Su', $body, 2);
        $description = isset($parts[1]) ? $descriptionFactory->create($parts[1], $context) : null;
        // https://tools.ietf.org/html/rfc2396#section-3
        if (preg_match('#\w://\w#', $parts[0])) {
            return new static(new Url($parts[0]), $description);
        }
        return new static(new FqsenRef(self::resolveFqsen($parts[0], $typeResolver, $context)), $description);
    }
    private static function resolveFqsen(string $parts, ?FqsenResolver $fqsenResolver, ?TypeContext $context): Fqsen
    {
        Assert::notNull($fqsenResolver);
        $fqsenParts = explode('::', $parts);
        $resolved = $fqsenResolver->resolve($fqsenParts[0], $context);
        if (!array_key_exists(1, $fqsenParts)) {
            return $resolved;
        }
        return new Fqsen($resolved . '::' . $fqsenParts[1]);
    }
    /**
     * Returns the ref of this tag.
     */
    public function getReference(): Reference
    {
        return $this->refers;
    }
    /**
     * Returns a string representation of this tag.
     */
    public function __toString(): string
    {
        if ($this->description) {
            $description = $this->description->render();
        } else {
            $description = '';
        }
        $refers = (string) $this->refers;
        return $refers . ($description !== '' ? ($refers !== '' ? ' ' : '') . $description : '');
    }
}
