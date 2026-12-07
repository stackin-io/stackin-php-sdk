<?php

declare(strict_types=1);

namespace Stackin\Br;

/**
 * The item of another document an NF-e line refers to (det/DFeReferenciado):
 * `accessKey` is the 44-character key of the referenced document, of any model,
 * and `itemNumber` its line, 1 to 990.
 */
final class ReferencedDocument
{
    public readonly string $accessKey;

    public readonly ?int $itemNumber;

    public function __construct(string $accessKey, ?int $itemNumber = null)
    {
        $this->accessKey = Check::requiredPattern(
            $accessKey,
            'referenced_document.access_key',
            '/^[0-9]{6}[0-9A-Z]{12}[0-9]{26}$/D',
            'the 44-character access key',
        );

        if ($itemNumber !== null) {
            Check::requiredIntegerRange(
                $itemNumber,
                'referenced_document.item_number',
                1,
                990,
            );
        }

        $this->itemNumber = $itemNumber;
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return Check::compact([
            'access_key' => $this->accessKey,
            'item_number' => $this->itemNumber,
        ]);
    }
}
