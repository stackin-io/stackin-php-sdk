<?php

declare(strict_types=1);

namespace Stackin;

use Stackin\Br\Decimals;
use Stackin\Br\Product;
use Stackin\Errors\InvoiceError;
use stdClass;

/**
 * The company's catalog of products and services: what it sells, kept
 * once and named by Product::$itemId on an issuance line.
 *
 * It is company data, like everything on Invoice, so every method takes a
 * $company for one call. Reading needs invoice:read; saving, editing and
 * deactivating need invoice:issue. An item is a `product` (NF-e) or a
 * `service` (NFS-e); a fiscal field of the other kind is refused.
 *
 * The rules on the fields are the API's: a refusal comes back as an
 * ApiError 422. Nothing fiscal is required to save an item; an NF-e still
 * refuses a line without ncm and cfop when it is issued.
 */
final class Items extends Client
{
    /**
     * A page of the company's items, by description unless $sortBy says
     * otherwise.
     *
     * $kind is product or service. $search matches part of the
     * description, code or external reference (digits also match ncm and
     * gtin). $source is manual, import, nuvemshop or invoice. The API
     * lists the active items when $isActive is null; false lists the
     * deactivated ones. $sortBy takes description, code, unit_price,
     * last_used_at, created_at or uses_count. The envelope is returned as
     * the API sends it.
     *
     * @return array<string, mixed>
     */
    public function list(
        ?string $kind = null,
        ?string $search = null,
        ?string $source = null,
        ?bool $isActive = null,
        ?int $limit = null,
        ?int $offset = null,
        ?string $sortBy = null,
        ?string $orderBy = null,
        ?string $company = null,
    ): array {
        $query = [];
        if ($kind !== null) {
            $query['kind'] = $kind;
        }
        if ($search !== null && $search !== '') {
            $query['search'] = $search;
        }
        if ($source !== null) {
            $query['source'] = $source;
        }
        if ($isActive !== null) {
            $query['is_active'] = $isActive ? 'true' : 'false';
        }
        $query += self::pageQuery($limit, $offset, $sortBy, $orderBy);

        return $this->request('GET', '/items', query: $query, company: $company);
    }

    /**
     * One item, deactivated or not. Another company's is a 404.
     *
     * @return array<string, mixed>
     */
    public function get(string $itemId, ?string $company = null): array
    {
        $escaped = FiscalReference::segment($itemId);

        return $this->request('GET', "/items/{$escaped}", company: $company);
    }

    /**
     * Saves an item, or updates the company's existing one: the same
     * $externalReference, or the same $code when none is sent. Sending the
     * same arguments twice never makes two items. Only what is passed
     * (not null) is sent, so an update leaves the other fields alone; the
     * item keeps its source and its active state. $source (manual, import,
     * nuvemshop or invoice; manual when left out) is used only when the
     * item is created.
     *
     * ItemSaved::$created tells the 201 (new) from the 200 (updated). A
     * $code that belongs to another item is an ItemAlreadyExistsError.
     * $issRetained is for a service; $origin needs $taxSituation.
     * $netWeight and $grossWeight (kg per unit, up to 6 places) are for a
     * product and fill the issuance line's weights. $ibsCbsCst (3 digits)
     * and $ibsCbsClass (cClassTrib, 6 digits) go together and fill the
     * line's IBS/CBS group when it sends one without them. $nbs (nine digits
     * or dotted) is the service's NBS code and fills the NFS-e line's.
     */
    public function upsert(
        string $kind,
        string $description,
        ?string $code = null,
        float|string|null $unitPrice = null,
        ?string $unit = null,
        ?string $source = null,
        ?string $externalReference = null,
        ?string $notes = null,
        ?string $ncm = null,
        ?string $cfop = null,
        ?string $taxSituation = null,
        ?string $origin = null,
        ?string $cest = null,
        ?string $gtin = null,
        ?string $serviceCode = null,
        ?bool $issRetained = null,
        float|string|null $netWeight = null,
        float|string|null $grossWeight = null,
        ?string $ibsCbsCst = null,
        ?string $ibsCbsClass = null,
        ?string $company = null,
        ?string $nbs = null,
    ): ItemSaved {
        $fields = [
            'kind' => $kind,
            'description' => $description,
            'code' => $code,
            'unit_price' => $unitPrice === null ? null : Product::priceString($unitPrice),
            'unit' => $unit,
            'source' => $source,
            'external_reference' => $externalReference,
            'notes' => $notes,
            'ncm' => $ncm,
            'cfop' => $cfop,
            'tax_situation' => $taxSituation,
            'origin' => $origin,
            'cest' => $cest,
            'gtin' => $gtin,
            'service_code' => $serviceCode,
            'iss_retained' => $issRetained,
            'net_weight' => Decimals::optional($netWeight, 'netWeight', 6),
            'gross_weight' => Decimals::optional($grossWeight, 'grossWeight', 6),
            'ibs_cbs_cst' => $ibsCbsCst,
            'ibs_cbs_class' => $ibsCbsClass,
            'nbs' => $nbs,
        ];
        $payload = array_filter($fields, static fn (mixed $value): bool => $value !== null);

        [$status, $body] = $this->sendWithStatus('POST', '/items', $payload, company: $company);
        $decoded = $body !== '' ? json_decode($body, true) : [];
        $decoded = is_array($decoded) ? $decoded : [];
        $data = $decoded['result'] ?? $decoded;

        return new ItemSaved(is_array($data) ? $data : [], $status === 201);
    }

    /**
     * Same request as upsert(), answering the item alone. Kept for parity
     * with Clients::create(); it does not fail on an existing item, it
     * updates it. Use upsert() when it matters which happened.
     *
     * @return array<array-key, mixed>
     */
    public function create(
        string $kind,
        string $description,
        ?string $code = null,
        float|string|null $unitPrice = null,
        ?string $unit = null,
        ?string $source = null,
        ?string $externalReference = null,
        ?string $notes = null,
        ?string $ncm = null,
        ?string $cfop = null,
        ?string $taxSituation = null,
        ?string $origin = null,
        ?string $cest = null,
        ?string $gtin = null,
        ?string $serviceCode = null,
        ?bool $issRetained = null,
        float|string|null $netWeight = null,
        float|string|null $grossWeight = null,
        ?string $ibsCbsCst = null,
        ?string $ibsCbsClass = null,
        ?string $company = null,
        ?string $nbs = null,
    ): array {
        return $this->upsert(
            $kind,
            $description,
            $code,
            $unitPrice,
            $unit,
            $source,
            $externalReference,
            $notes,
            $ncm,
            $cfop,
            $taxSituation,
            $origin,
            $cest,
            $gtin,
            $serviceCode,
            $issRetained,
            $netWeight,
            $grossWeight,
            $ibsCbsCst,
            $ibsCbsClass,
            $company,
            $nbs,
        )->item;
    }

    /**
     * Changes only the fields in $changes, keyed by their API names: kind,
     * description, code, unit_price, unit, external_reference, notes, ncm,
     * cfop, tax_situation, origin, cest, gtin, service_code, iss_retained,
     * net_weight, gross_weight, ibs_cbs_cst, ibs_cbs_class, nbs,
     * is_active. A null value clears the field.
     *
     * The API checks the item as a whole, so turning a product into a
     * service while it still has an ncm is refused (422); taking another
     * item's code or external_reference is an ItemAlreadyExistsError.
     *
     * @param array<string, mixed> $changes
     * @return array<string, mixed>
     */
    public function update(string $itemId, array $changes, ?string $company = null): array
    {
        $escaped = FiscalReference::segment($itemId);
        $price = $changes['unit_price'] ?? null;
        if (is_int($price) || is_float($price) || is_string($price)) {
            $changes['unit_price'] = Product::priceString(
                is_string($price) ? $price : (float) $price
            );
        }
        foreach (['net_weight', 'gross_weight'] as $field) {
            $weight = $changes[$field] ?? null;
            if (is_int($weight) || is_float($weight) || is_string($weight)) {
                $changes[$field] = Decimals::format(
                    is_int($weight) ? (float) $weight : $weight,
                    $field,
                    6,
                );
            }
        }
        $body = $changes === [] ? new stdClass() : $changes;

        return $this->request('PATCH', "/items/{$escaped}", json: $body, company: $company);
    }

    /**
     * Deactivates an item: kept, left out of list() by default, and
     * refused on issue until reactivate() brings it back. It still holds
     * its code and external reference.
     */
    public function deactivate(string $itemId, ?string $company = null): void
    {
        $escaped = FiscalReference::segment($itemId);

        $this->send('DELETE', "/items/{$escaped}", company: $company);
    }

    /**
     * Brings a deactivated item back, and returns it.
     *
     * @return array<string, mixed>
     */
    public function reactivate(string $itemId, ?string $company = null): array
    {
        return $this->update($itemId, ['is_active' => true], $company);
    }

    /**
     * The item's gallery: enabled, max_images, max_file_bytes,
     * max_url_bytes, content_types and data, the images in order. Every
     * image's `url` is signed and valid for one hour, and null while it
     * cannot be signed: read again for a fresh one, never store it.
     * Sending and removing answer 503 while `enabled` is false. Needs
     * product:read or service:read by the item's kind.
     *
     * @return array<string, mixed>
     */
    public function images(string $itemId, ?string $company = null): array
    {
        $escaped = FiscalReference::segment($itemId);

        return $this->request('GET', "/items/{$escaped}/images", company: $company);
    }

    /**
     * Sends an image. $file is a path to read or the image's bytes; the
     * API judges the type, size and dimensions, not the SDK. $filename
     * names the bytes form (a path keeps its own name). $isPrimary makes
     * it the primary; the first image of an item is one anyway.
     *
     * ItemImageSaved::$created is true for the 201 and false for the 200
     * answering an image the item already had. A gallery at its limit is
     * an ItemImageLimitReachedError; sending switched off, an
     * ItemImagesUnavailableError. Up to 120 sends a minute per company
     * (RateLimitedError). Needs product:write or service:write.
     */
    public function addImage(
        string $itemId,
        string $file,
        bool $isPrimary = false,
        ?string $filename = null,
        ?string $company = null,
    ): ItemImageSaved {
        $escaped = FiscalReference::segment($itemId);

        [$contents, $name] = self::imageBytes($file, $filename);
        $multipart = [
            ['name' => 'file', 'contents' => $contents, 'filename' => $name],
            ['name' => 'is_primary', 'contents' => $isPrimary ? 'true' : 'false'],
        ];

        [$status, $body] = $this->sendWithStatus(
            'POST',
            "/items/{$escaped}/images",
            company: $company,
            multipart: $multipart,
        );

        return self::imageSaved($status, $body);
    }

    /**
     * Asks the API to download an image from $url (https, port 443, a
     * public address). $source is manual, nuvemshop, yampi, wix, shopify
     * or woocommerce; with $externalReference, the same source and
     * reference are kept once and a repeat answers created false.
     * Needs product:write or service:write.
     */
    public function addImageUrl(
        string $itemId,
        string $url,
        string $source = 'manual',
        ?string $externalReference = null,
        bool $isPrimary = false,
        ?string $company = null,
    ): ItemImageSaved {
        $escaped = FiscalReference::segment($itemId);
        $payload = ['url' => $url, 'source' => $source, 'is_primary' => $isPrimary];

        if ($externalReference !== null) {
            $payload['external_reference'] = $externalReference;
        }

        [$status, $body] = $this->sendWithStatus(
            'POST',
            "/items/{$escaped}/images/url",
            $payload,
            company: $company,
        );

        return self::imageSaved($status, $body);
    }

    /**
     * Puts the gallery in the order of $imageIds, every image once; a
     * list that misses one or repeats one is a 422. The primary does not
     * change. Answers the gallery. Needs product:write or service:write.
     *
     * @param list<string> $imageIds
     * @return array<string, mixed>
     */
    public function orderImages(string $itemId, array $imageIds, ?string $company = null): array
    {
        $escaped = FiscalReference::segment($itemId);

        return $this->request(
            'PUT',
            "/items/{$escaped}/images/order",
            ['image_ids' => array_values($imageIds)],
            company: $company,
        );
    }

    /**
     * Makes one image the primary and answers the gallery. Needs
     * product:write or service:write.
     *
     * @return array<string, mixed>
     */
    public function setPrimaryImage(string $itemId, string $imageId, ?string $company = null): array
    {
        $escaped = FiscalReference::segment($itemId);
        $image = FiscalReference::segment($imageId);

        return $this->request(
            'PUT',
            "/items/{$escaped}/images/{$image}/primary",
            company: $company,
        );
    }

    /**
     * Removes an image; removing the primary promotes the next one.
     * Needs product:write or service:write.
     */
    public function deleteImage(string $itemId, string $imageId, ?string $company = null): void
    {
        $escaped = FiscalReference::segment($itemId);
        $image = FiscalReference::segment($imageId);

        $this->send('DELETE', "/items/{$escaped}/images/{$image}", company: $company);
    }

    /**
     * @return array{string, string}
     */
    private static function imageBytes(string $file, ?string $filename): array
    {
        if ($file === '' || str_contains($file, "\0") || !is_file($file)) {
            return [$file, $filename ?? 'image'];
        }

        if (!is_readable($file)) {
            throw new InvoiceError("cannot read the image file {$file}");
        }

        $contents = file_get_contents($file);

        if ($contents === false) {
            throw new InvoiceError("cannot read the image file {$file}");
        }

        return [$contents, $filename ?? basename($file)];
    }

    private static function imageSaved(int $status, string $body): ItemImageSaved
    {
        $decoded = $body !== '' ? json_decode($body, true) : [];
        $decoded = is_array($decoded) ? $decoded : [];
        $data = $decoded['result'] ?? $decoded;

        return new ItemImageSaved(is_array($data) ? $data : [], $status === 201);
    }
}
