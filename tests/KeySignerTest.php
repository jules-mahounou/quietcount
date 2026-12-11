<?php

declare(strict_types=1);

namespace Quietcount\Tests;

use PHPUnit\Framework\TestCase;
use Quietcount\KeySigner;

final class KeySignerTest extends TestCase
{
    private const SECRET = 'a-secret-of-at-least-16-chars';

    public function testASignatureIsAcceptedForItsKey(): void
    {
        $signer = new KeySigner(self::SECRET);

        self::assertTrue($signer->verify('/about', $signer->sign('/about')));
    }

    public function testASignatureIsRefusedForAnotherKey(): void
    {
        $signer = new KeySigner(self::SECRET);

        self::assertFalse($signer->verify('/contact', $signer->sign('/about')));
    }

    public function testAMadeUpSignatureIsRefused(): void
    {
        self::assertFalse((new KeySigner(self::SECRET))->verify('/about', 'not-a-signature'));
    }

    public function testTheSignatureIsStable(): void
    {
        self::assertSame(
            (new KeySigner(self::SECRET))->sign('/about'),
            (new KeySigner(self::SECRET))->sign('/about'),
        );
    }

    public function testAnotherSecretGivesAnotherSignature(): void
    {
        self::assertNotSame(
            (new KeySigner(self::SECRET))->sign('/about'),
            (new KeySigner('another-secret-16-chars-min'))->sign('/about'),
        );
    }

    public function testAShortSecretIsRefused(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        new KeySigner('too-short');
    }
}
