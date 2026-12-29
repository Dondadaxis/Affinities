<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Tests\DatabaseTestCase;
use Symfony\Component\DomCrawler\Crawler;

final class MatchsTriTest extends DatabaseTestCase
{
    private int $luneId;
    private int $pixelId;
    private int $mareeId;

    protected function setUp(): void
    {
        parent::setUp();
        $this->luneId = (int) $this->creerProfil('Lune29', 28, 'Brest')->getId();
        $this->pixelId = (int) $this->creerProfil('Pixel35', 31, 'Rennes')->getId();
        $this->mareeId = (int) $this->creerProfil('Maree29', 26, 'Brest')->getId();

        $this->creerCoeur('Lune29', 'Pixel35');
        $this->creerCoeur('Pixel35', 'Lune29');
        $this->creerCoeur('Lune29', 'Maree29');
        $this->creerCoeur('Maree29', 'Lune29');

        // Des dates distinctes rendent le tri par date vérifiable indépendamment du pseudo.
        $connection = $this->entityManager()->getConnection();
        $connection->executeStatement(
            'UPDATE coeur SET date_envoi = ? WHERE emetteur_id = ? AND destinataire_id = ?',
            ['2026-01-02 10:00:00', $this->luneId, $this->pixelId]
        );
        $connection->executeStatement(
            'UPDATE coeur SET date_envoi = ? WHERE emetteur_id = ? AND destinataire_id = ?',
            ['2026-01-01 10:00:00', $this->luneId, $this->mareeId]
        );
        $this->entityManager()->clear();
    }

    public function testMatchsTriesParPseudoDansLesDeuxSens(): void
    {
        $this->choisirProfil('Lune29');

        $crawler = $this->client->request('GET', '/mes-coeurs?tri=pseudo&dir=asc');
        self::assertSame(['Maree29', 'Pixel35'], $this->pseudosMatchs($crawler));

        $crawler = $this->client->request('GET', '/mes-coeurs?tri=pseudo&dir=desc');
        self::assertSame(['Pixel35', 'Maree29'], $this->pseudosMatchs($crawler));
    }

    public function testMatchsTriesParDateEtParametresInconnusRefuses(): void
    {
        $this->choisirProfil('Lune29');

        $crawler = $this->client->request('GET', '/mes-coeurs?tri=date&dir=asc');
        self::assertSame(['Maree29', 'Pixel35'], $this->pseudosMatchs($crawler));

        $crawler = $this->client->request('GET', '/mes-coeurs?tri=date&dir=desc');
        self::assertSame(['Pixel35', 'Maree29'], $this->pseudosMatchs($crawler));

        // La liste blanche retombe sur le comportement initial : date décroissante.
        $crawler = $this->client->request('GET', '/mes-coeurs?tri=inconnu&dir=inconnu');
        self::assertSame(['Pixel35', 'Maree29'], $this->pseudosMatchs($crawler));
    }

    /**
     * @return string[]
     */
    private function pseudosMatchs(Crawler $crawler): array
    {
        return $crawler->filter('.section-coeurs')->eq(0)->filter('.carte h3')->each(
            static fn (Crawler $titre): string => trim($titre->text())
        );
    }
}
