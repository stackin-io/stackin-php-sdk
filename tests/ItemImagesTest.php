<?php

declare(strict_types=1);

namespace Stackin\Tests;

use GuzzleHttp\Psr7\Response;
use PHPUnit\Framework\TestCase;
use Stackin\Errors\ApiError;
use Stackin\Errors\InvoiceError;
use Stackin\Errors\ItemImageLimitReachedError;
use Stackin\Errors\ItemImageNotFoundError;
use Stackin\Errors\ItemImagesUnavailableError;
use Stackin\Errors\RateLimitedError;
use Stackin\Items;

final class ItemImagesTest extends TestCase
{
    use RecordsRequests;

    private const ITEM = '3f1a9c2e-5b7d-4e08-8a61-2c9d4e7f1b30';
    private const IMAGE = '9a7e1c44-0d2b-4f55-bb3a-6e81d2c0f7a1';

    private function items(Response $response, ?string $company = null): Items
    {
        $client = new Items(apiKey: 'k', baseUrl: 'https://sdk.test', company: $company);
        $this->answering($client, $response);

        return $client;
    }

    private static function refusal(int $status, string $code): Response
    {
        return self::json(['detail' => ['code' => $code, 'message' => 'refused']], $status);
    }

    private function field(string $name, string $value): string
    {
        return '/name="' . $name . '"\r\n(?:[^\r]+\r\n)*\r\n' . $value . '\r\n/';
    }

    public function testImagesReadsTheGallery(): void
    {
        $gallery = ['enabled' => true, 'max_images' => 10, 'data' => [['id' => self::IMAGE]]];
        $result = $this->items(self::json($gallery))->images(self::ITEM);

        $this->assertSame($gallery, $result);
        $this->assertSame('GET', $this->request()->getMethod());
        $this->assertSame(self::base() . '/items/' . self::ITEM . '/images', $this->url());
    }

    public function testImagesSendsTheCompany(): void
    {
        $this->items(self::json(['data' => []]))->images(self::ITEM, 'company-1');
        $this->assertSame('company-1', $this->request()->getHeaderLine('X-Stackin-Company'));
    }

    public function testAddImageSendsTheBytesAsMultipart(): void
    {
        $saved = $this->items(self::json(['id' => self::IMAGE], 201))
            ->addImage(self::ITEM, "\x89PNG\r\n\x1a\nbytes", true, 'photo.png');

        $this->assertTrue($saved->created);
        $this->assertSame(['id' => self::IMAGE], $saved->image);

        $request = $this->request();
        $this->assertSame('POST', $request->getMethod());
        $this->assertSame(self::base() . '/items/' . self::ITEM . '/images', $this->url());
        $type = $request->getHeaderLine('Content-Type');
        $this->assertStringStartsWith('multipart/form-data', $type);

        $body = (string) $request->getBody();
        $this->assertStringContainsString('name="file"; filename="photo.png"', $body);
        $this->assertStringContainsString("\x89PNG\r\n\x1a\nbytes", $body);
        $this->assertMatchesRegularExpression($this->field('is_primary', 'true'), $body);
    }

    public function testAddImageReadsAPathAndKeepsItsName(): void
    {
        $path = (string) tempnam(sys_get_temp_dir(), 'img');
        file_put_contents($path, 'file-bytes');

        try {
            $this->items(self::json(['id' => self::IMAGE], 201))->addImage(self::ITEM, $path);
        } finally {
            unlink($path);
        }

        $body = (string) $this->request()->getBody();
        $this->assertStringContainsString('filename="' . basename($path) . '"', $body);
        $this->assertStringContainsString('file-bytes', $body);
        $this->assertMatchesRegularExpression($this->field('is_primary', 'false'), $body);
    }

    public function testAddImageAnswers200AsNotCreated(): void
    {
        $saved = $this->items(self::json(['id' => self::IMAGE], 200))
            ->addImage(self::ITEM, 'bytes');

        $this->assertFalse($saved->created);
    }

    public function testAddImageUrlSendsJson(): void
    {
        $saved = $this->items(self::json(['id' => self::IMAGE], 201))->addImageUrl(
            self::ITEM,
            'https://cdn.test/a.jpg',
            'nuvemshop',
            '77',
            true,
        );

        $this->assertTrue($saved->created);

        $request = $this->request();
        $this->assertSame('POST', $request->getMethod());
        $this->assertSame(self::base() . '/items/' . self::ITEM . '/images/url', $this->url());
        $this->assertSame(
            [
                'url' => 'https://cdn.test/a.jpg',
                'source' => 'nuvemshop',
                'is_primary' => true,
                'external_reference' => '77',
            ],
            json_decode((string) $request->getBody(), true),
        );
    }

    public function testAddImageUrlOmitsAnAbsentReference(): void
    {
        $this->items(self::json(['id' => self::IMAGE], 200))
            ->addImageUrl(self::ITEM, 'https://cdn.test/a.jpg');

        $this->assertSame(
            ['url' => 'https://cdn.test/a.jpg', 'source' => 'manual', 'is_primary' => false],
            json_decode((string) $this->request()->getBody(), true),
        );
    }

    public function testOrderImagesSendsEveryId(): void
    {
        $gallery = ['data' => [['id' => 'b'], ['id' => 'a']]];
        $result = $this->items(self::json($gallery))->orderImages(self::ITEM, ['b', 'a']);

        $this->assertSame($gallery, $result);
        $this->assertSame('PUT', $this->request()->getMethod());
        $this->assertSame(self::base() . '/items/' . self::ITEM . '/images/order', $this->url());
        $this->assertSame(
            ['image_ids' => ['b', 'a']],
            json_decode((string) $this->request()->getBody(), true),
        );
    }

    public function testSetPrimaryImageAnswersTheGallery(): void
    {
        $gallery = ['data' => [['id' => self::IMAGE, 'is_primary' => true]]];
        $result = $this->items(self::json($gallery))->setPrimaryImage(self::ITEM, self::IMAGE);

        $this->assertSame($gallery, $result);
        $this->assertSame('PUT', $this->request()->getMethod());
        $this->assertSame(
            self::base() . '/items/' . self::ITEM . '/images/' . self::IMAGE . '/primary',
            $this->url(),
        );
        $this->assertSame('', (string) $this->request()->getBody());
    }

    public function testDeleteImageDecodesNothing(): void
    {
        $this->items(new Response(204))->deleteImage(self::ITEM, self::IMAGE);

        $this->assertSame('DELETE', $this->request()->getMethod());
        $this->assertSame(
            self::base() . '/items/' . self::ITEM . '/images/' . self::IMAGE,
            $this->url(),
        );
    }

    public function testIdsAreEscapedAsOneSegment(): void
    {
        $this->items(self::json(['data' => []]))->images('a/b c');
        $this->assertStringContainsString('/items/a%2Fb%20c/images', $this->url());
    }

    public function testDotsAreRefused(): void
    {
        $this->expectException(InvoiceError::class);
        $this->items(self::json([]))->images('..');
    }

    public function testDotImageIdIsRefused(): void
    {
        $this->expectException(InvoiceError::class);
        $this->items(self::json([]))->deleteImage(self::ITEM, '.');
    }

    public function testImageNotFound(): void
    {
        $response = self::refusal(404, 'ITEM_IMAGE_NOT_FOUND');

        $this->expectException(ItemImageNotFoundError::class);
        $this->items($response)->deleteImage(self::ITEM, self::IMAGE);
    }

    public function testLimitReached(): void
    {
        $response = self::refusal(409, 'ITEM_IMAGE_LIMIT_REACHED');

        $this->expectException(ItemImageLimitReachedError::class);
        $this->items($response)->addImage(self::ITEM, 'bytes');
    }

    public function testUnavailable(): void
    {
        $response = self::refusal(503, 'ITEM_IMAGES_UNAVAILABLE');

        $this->expectException(ItemImagesUnavailableError::class);
        $this->items($response)->addImageUrl(self::ITEM, 'https://cdn.test/a.jpg');
    }

    public function testOtherRefusalsKeepTheirCode(): void
    {
        $response = self::refusal(422, 'ITEM_IMAGE_UNSUPPORTED_TYPE');

        try {
            $this->items($response)->addImage(self::ITEM, 'bytes');
            $this->fail('expected an ApiError');
        } catch (ApiError $error) {
            $this->assertSame(422, $error->statusCode);
            $this->assertSame('ITEM_IMAGE_UNSUPPORTED_TYPE', $error->errorCode);
            $this->assertNotInstanceOf(ItemImageNotFoundError::class, $error);
        }
    }

    public function testTooLargeKeepsItsStatus(): void
    {
        $response = self::refusal(413, 'ITEM_IMAGE_TOO_LARGE');

        try {
            $this->items($response)->addImage(self::ITEM, 'bytes');
            $this->fail('expected an ApiError');
        } catch (ApiError $error) {
            $this->assertSame(413, $error->statusCode);
            $this->assertSame('ITEM_IMAGE_TOO_LARGE', $error->errorCode);
        }
    }

    public function testRateLimitStaysRateLimited(): void
    {
        $this->expectException(RateLimitedError::class);
        $this->items(self::json(['detail' => 'slow down'], 429))->addImage(self::ITEM, 'bytes');
    }

    public function testUnreadablePathIsRefused(): void
    {
        $path = (string) tempnam(sys_get_temp_dir(), 'img');
        chmod($path, 0000);

        try {
            if (is_readable($path)) {
                $this->markTestSkipped('the file stays readable for this user');
            }

            $this->expectException(InvoiceError::class);
            $this->items(self::json([]))->addImage(self::ITEM, $path);
        } finally {
            chmod($path, 0600);
            unlink($path);
        }
    }
}
