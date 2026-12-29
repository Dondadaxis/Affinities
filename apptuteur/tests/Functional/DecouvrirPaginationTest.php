<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Tests\DatabaseTestCase;
use Symfony\Component\DomCrawler\Crawler;

final class DecouvrirPaginationTest extends DatabaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->creerProfil('Lune29', 28, 'Brest');
        foreach (['Alpha', 'Bravo', 'Charlie', 'Delta', 'Echo', 'Foxtrot', 'Golf', 'Hotel'] as $pseudo) {
            $this->creerProfil($pseudo, 30, 'Brest');
        }
        $this->creerProfil('Rennes1', 30, 'Rennes');
    }

    public function testSixProfilsParPageEtFiltresConservesDansLesLiens(): void
    {
        $this->choisirProfil('Lune29');
        $uri = '/decouvrir?ville=Brest&ageMin=18&ageMax=99';

        $crawler = $this->client->request('GET', $uri.'&page=1');

        self::assertResponseIsSuccessful();
        self::assertCount(6, $crawler->filter('.grille .carte'));
        $navigation = $crawler->filter('nav[aria-label="Pages de résultats"]');
        self::assertCount(1, $navigation);
        self::assertStringContainsString('Page 1 sur 2', $navigation->text());
        $hrefs = $navigation->filter('a')->each(
            static fn (Crawler $lien): ?string => $lien->attr('href')
        );
        self::assertCount(2, $hrefs);
        foreach ($hrefs as $href) {
            self::assertIsString($href);
            self::assertStringContainsString('ville=Brest', $href);
            self::assertStringContainsString('ageMin=18', $href);
            self::assertStringContainsString('ageMax=99', $href);
        }
        $pseudosPage1 = $this->pseudosCartes($crawler);

        $crawler = $this->client->request('GET', $uri.'&page=2');

        self::assertCount(2, $crawler->filter('.grille .carte'));
        self::assertStringContainsString(
            'Page 2 sur 2',
            $crawler->filter('nav[aria-label="Pages de résultats"]')->text()
        );
        $pseudosPage2 = $this->pseudosCartes($crawler);
        self::assertSame([], array_intersect($pseudosPage1, $pseudosPage2));
        self::assertCount(8, array_unique(array_merge($pseudosPage1, $pseudosPage2)));
    }

    public function testPageInvalideEtPageTropGrandeSontBornes(): void
    {
        $this->choisirProfil('Lune29');

        $crawler = $this->client->request('GET', '/decouvrir?ville=Brest&page=invalide');
        self::assertCount(6, $crawler->filter('.grille .carte'));
        self::assertStringContainsString(
            'Page 1 sur 2',
            $crawler->filter('nav[aria-label="Pages de résultats"]')->text()
        );

        $crawler = $this->client->request('GET', '/decouvrir?ville=Brest&page=99');
        self::assertCount(2, $crawler->filter('.grille .carte'));
        self::assertStringContainsString(
            'Page 2 sur 2',
            $crawler->filter('nav[aria-label="Pages de résultats"]')->text()
        );
    }

    /**
     * @return string[]
     */
    private function pseudosCartes(Crawler $crawler): array
    {
        return $crawler->filter('.grille .carte h2')->each(
            static fn (Crawler $titre): string => trim($titre->text())
        );
    }
}
