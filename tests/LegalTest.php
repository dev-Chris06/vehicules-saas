<?php

declare(strict_types=1);

namespace App\Tests;

use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class LegalTest extends WebTestCase
{
    public function testLegalPagesArePublicAndLinked(): void
    {
        $browser = self::createClient();

        foreach ([
            '/conditions-generales' => 'Conditions générales d’utilisation',
            '/confidentialite' => 'Politique de confidentialité',
            '/mentions-legales' => 'Mentions légales',
        ] as $path => $heading) {
            $browser->request('GET', $path);
            self::assertResponseIsSuccessful();
            self::assertSelectorTextContains('h1', $heading);
            self::assertSelectorExists('footer a[href="/conditions-generales"]');
            self::assertSelectorExists('footer a[href="/confidentialite"]');
            self::assertSelectorExists('footer a[href="/mentions-legales"]');
        }

        $browser->request('GET', '/inscription');
        self::assertResponseIsSuccessful();
        self::assertSelectorExists('a[href="/conditions-generales"]');
        self::assertSelectorExists('a[href="/confidentialite"]');
    }
}
