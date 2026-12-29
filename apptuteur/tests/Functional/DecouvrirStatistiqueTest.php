<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Tests\DatabaseTestCase;
use Symfony\Component\DomCrawler\Crawler;

final class DecouvrirStatistiqueTest extends DatabaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        $this->creerProfil('Lune29', 28, 'Brest');
        $this->creerProfil('Pixel35', 31, 'Rennes');
        $this->creerProfil('Maree29', 26, 'Brest');
        $this->creerProfil('Etoile', 25, 'Rennes');
        $this->creerProfil('Nomade', 34, 'Quimper');
    }

    public function testDecouvrirSansProfilRedirigeVersConnexion(): void
    {
        $this->client->request('GET', '/decouvrir');

        self::assertResponseRedirects('/demo/connexion');
    }

    public function testDecouvrirExclutSoiEtLesDestinatairesContactes(): void
    {
        $this->choisirProfil('Lune29');
        $this->creerCoeur('Lune29', 'Pixel35');

        $crawler = $this->client->request('GET', '/decouvrir');

        self::assertResponseIsSuccessful();
        self::assertCount(3, $crawler->filter('.grille .carte'));
        $texte = $crawler->filter('.grille')->text();
        self::assertStringNotContainsString('Lune29', $texte);
        self::assertStringNotContainsString('Pixel35', $texte);
        self::assertStringContainsString('Maree29', $texte);
        self::assertStringContainsString('Etoile', $texte);
        self::assertStringContainsString('Nomade', $texte);
    }

    public function testFiltresVilleEtBornesAge(): void
    {
        $this->choisirProfil('Lune29');

        $crawler = $this->client->request('GET', '/decouvrir?ville=Brest');
        self::assertCount(1, $crawler->filter('.grille .carte'));
        self::assertStringContainsString('Maree29', $crawler->filter('.grille')->text());
        self::assertSame('Brest', $crawler->filter('input[name="ville"]')->attr('value'));

        $crawler = $this->client->request('GET', '/decouvrir?ageMin=25&ageMax=30');
        self::assertCount(2, $crawler->filter('.grille .carte'));
        self::assertSame('25', $crawler->filter('input[name="ageMin"]')->attr('value'));
        self::assertSame('30', $crawler->filter('input[name="ageMax"]')->attr('value'));

        $crawler = $this->client->request('GET', '/decouvrir?ageMin=34');
        self::assertCount(1, $crawler->filter('.grille .carte'));
        self::assertStringContainsString('Nomade', $crawler->filter('.grille')->text());

        $crawler = $this->client->request('GET', '/decouvrir?ageMax=24');
        self::assertCount(0, $crawler->filter('.grille .carte'));
        self::assertStringContainsString('Aucun profil à découvrir', $crawler->filter('.grille')->text());
    }

    public function testAgesIncoherentsOuHorsLimitesProduisentErreurSansResultat(): void
    {
        $this->choisirProfil('Lune29');

        $crawler = $this->client->request('GET', '/decouvrir?ageMin=30&ageMax=25');
        self::assertResponseIsSuccessful();
        self::assertSame("L'âge minimum ne peut pas dépasser l'âge maximum.", $crawler->filter('.erreur')->text());
        self::assertCount(0, $crawler->filter('.grille .carte'));
        self::assertSame('30', $crawler->filter('input[name="ageMin"]')->attr('value'));
        self::assertSame('25', $crawler->filter('input[name="ageMax"]')->attr('value'));

        $crawler = $this->client->request('GET', '/decouvrir?ageMin=17');
        self::assertSame('Les âges doivent être compris entre 18 et 99 ans.', $crawler->filter('.erreur')->text());
        self::assertCount(0, $crawler->filter('.grille .carte'));
    }

    public function testStatistiquesSontCoherentesAvecLaBaseEtLimiteesAuTopTrois(): void
    {
        $this->creerCoeur('Lune29', 'Pixel35');
        $this->creerCoeur('Maree29', 'Pixel35');
        $this->creerCoeur('Etoile', 'Pixel35');
        $this->creerCoeur('Pixel35', 'Lune29');
        $this->creerCoeur('Nomade', 'Lune29');
        $this->creerCoeur('Pixel35', 'Maree29');
        $this->creerCoeur('Nomade', 'Etoile');

        $crawler = $this->client->request('GET', '/statistiques');

        self::assertResponseIsSuccessful();
        $connection = $this->entityManager()->getConnection();
        $actifs = (int) $connection->fetchOne('SELECT COUNT(*) FROM profil WHERE actif = 1');
        $total = (int) $connection->fetchOne('SELECT COUNT(*) FROM coeur');
        $compteurs = $crawler->filter('.carte strong');
        self::assertCount(2, $compteurs);
        self::assertSame((string) $actifs, trim($compteurs->eq(0)->text()));
        self::assertSame((string) $total, trim($compteurs->eq(1)->text()));

        $tables = $crawler->filter('table');
        $villes = $tables->eq(0)->filter('tbody tr');
        self::assertCount(3, $villes);
        $this->assertLigne($villes->eq(0), ['Brest', '2']);
        $this->assertLigne($villes->eq(1), ['Rennes', '2']);
        $this->assertLigne($villes->eq(2), ['Quimper', '1']);

        $classement = $tables->eq(1)->filter('tbody tr');
        self::assertCount(3, $classement);
        $this->assertLigne($classement->eq(0), ['Pixel35', '3']);
        $this->assertLigne($classement->eq(1), ['Lune29', '2']);
        $this->assertLigne($classement->eq(2), ['Etoile', '1']);
    }

    private function assertLigne(Crawler $row, array $expected): void
    {
        $cells = $row->filter('td');
        self::assertCount(count($expected), $cells);
        foreach ($expected as $index => $value) {
            self::assertSame($value, trim($cells->eq($index)->text()));
        }
    }
}
