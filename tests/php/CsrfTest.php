<?php
declare(strict_types=1);

namespace EsmaPhotos\Tests;

use EsmaPhotos\Csrf;
use EsmaPhotos\Http\ErreurHttp;
use PHPUnit\Framework\TestCase;

final class CsrfTest extends TestCase
{
    protected function setUp(): void
    {
        $_SESSION = [];
    }

    public function test_bon_jeton_accepte(): void
    {
        $jeton = Csrf::jeton();
        Csrf::verifier($jeton);
        self::assertSame($jeton, Csrf::jeton());
    }

    public function test_jeton_different_refuse(): void
    {
        Csrf::jeton();
        $this->expectExceptionCode(419);
        $this->expectException(ErreurHttp::class);
        Csrf::verifier('autre');
    }

    public function test_jeton_absent_refuse(): void
    {
        $this->expectExceptionCode(419);
        $this->expectException(ErreurHttp::class);
        Csrf::verifier(null);
    }
}
