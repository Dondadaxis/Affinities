<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Tests\DatabaseTestCase;

final class SessionTest extends DatabaseTestCase
{
    private int $luneId;
    private int $pixelId;

    protected function setUp(): void
    {
        parent::setUp();
        $this->luneId = (int) $this->creerProfil('Lune29', 28, 'Brest')->getId();
        $this->pixelId = (int) $this->creerProfil('Pixel35', 31, 'Rennes')->getId();
    }

    public function testMesCoeursSansProfilRedirigeVersConnexion(): void
    {
        $this->client->request('GET', '/mes-coeurs');

        self::assertResponseRedirects('/demo/connexion');
    }

    public function testIdentifiantAbsentProduit404(): void
    {
        $crawler = $this->client->request('GET', '/demo/connexion');
        $form = $this->formulaireAction($crawler, '/demo/connexion/'.$this->luneId);

        $this->client->request('POST', '/demo/connexion/999', $form->getValues());

        self::assertResponseStatusCodeSame(404);
        $crawler = $this->client->request('GET', '/');
        self::assertCount(0, $crawler->filter('.profil-courant'));
    }

    public function testPseudoCourantApparaitSurLesPagesPuisDisparait(): void
    {
        $this->choisirProfil('Lune29');

        $uris = [
            '/',
            '/profils',
            '/profils/'.$this->pixelId,
            '/decouvrir',
            '/mes-coeurs',
            '/statistiques',
        ];
        foreach ($uris as $uri) {
            $crawler = $this->client->request('GET', $uri);
            self::assertResponseIsSuccessful($uri);
            self::assertSame('Lune29', trim($crawler->filter('.profil-courant strong')->text()), $uri);
        }

        $this->deconnecter();
        $crawler = $this->client->request('GET', '/');
        self::assertCount(0, $crawler->filter('.profil-courant'));
        self::assertStringContainsString('Choisir un profil', $crawler->filter('.liens')->text());
    }
}
