<?php

namespace App\Entity;

use App\Repository\CoeurRepository;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

/**
 * Représente un cœur envoyé d'un profil vers un autre.
 *
 * La contrainte d'unicité sur le couple émetteur/destinataire complète les contrôles applicatifs.
 * Le couple est ordonné : les cœurs réciproques peuvent coexister et former un match.
 */
#[ORM\Entity(repositoryClass: CoeurRepository::class)]
#[ORM\UniqueConstraint(name: 'coeur_unique', columns: ['emetteur_id', 'destinataire_id'])]
class Coeur
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private ?Profil $emetteur = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private ?Profil $destinataire = null;

    #[ORM\Column(type: Types::DATETIME_IMMUTABLE)]
    private ?\DateTimeImmutable $dateEnvoi = null;

    public function __construct()
    {
        $this->dateEnvoi = new \DateTimeImmutable();
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getEmetteur(): ?Profil
    {
        return $this->emetteur;
    }

    public function setEmetteur(?Profil $emetteur): static
    {
        $this->emetteur = $emetteur;

        return $this;
    }

    public function getDestinataire(): ?Profil
    {
        return $this->destinataire;
    }

    public function setDestinataire(?Profil $destinataire): static
    {
        $this->destinataire = $destinataire;

        return $this;
    }

    public function getDateEnvoi(): ?\DateTimeImmutable
    {
        return $this->dateEnvoi;
    }
}
