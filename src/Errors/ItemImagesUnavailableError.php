<?php

declare(strict_types=1);

namespace Stackin\Errors;

/**
 * A 503 with detail.code ITEM_IMAGES_UNAVAILABLE: sending and removing
 * images is off, or storage failed. A gallery read says it first, in
 * `enabled`.
 */
final class ItemImagesUnavailableError extends ApiError
{
}
