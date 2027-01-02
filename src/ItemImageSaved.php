<?php

declare(strict_types=1);

namespace Stackin;

/**
 * The answer of Items::addImage() and Items::addImageUrl(): the image as
 * the API returns it, and whether the call stored it (201) or the item
 * already had it (200).
 */
final class ItemImageSaved
{
    /**
     * @param array<array-key, mixed> $image
     */
    public function __construct(
        public readonly array $image,
        public readonly bool $created,
    ) {
    }
}
