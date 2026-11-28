<?php

namespace AmpedWeb\GlideInABox\Tests\Unit;

use League\Flysystem\FilesystemOperator;
use PHPUnit\Framework\TestCase;
use AmpedWeb\GlideInABox\Response\ResponseFactory;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ResponseFactoryTest extends TestCase
{
    public function test_create_instance(): void
    {
        self::assertInstanceOf(ResponseFactory::class, new ResponseFactory());
    }

    public function test_create(): void
    {
        $cache = $this->createMock(FilesystemOperator::class);
        $cache->expects($this->once())->method('mimeType')->willReturn('image/jpeg');
        $cache->expects($this->once())->method('fileSize')->willReturn(0);

        $factory = new ResponseFactory();
        $response = $factory->create($cache, '');

        self::assertInstanceOf(StreamedResponse::class, $response);
        self::assertEquals('image/jpeg', $response->headers->get('Content-Type'));
        self::assertEquals('0', $response->headers->get('Content-Length'));
        $expires = $response->headers->get('Expires');
        self::assertNotNull($expires);
        self::assertStringContainsString(gmdate('D, d M Y H:i', strtotime('+1 years')), $expires);
        self::assertEquals('max-age=31536000, public', $response->headers->get('Cache-Control'));
    }
}
