<?php

namespace App\Entity;

use App\Repository\BlocageRepository;
use Doctrine\ORM\Mapping as ORM;

/**
 * Représente un blocage orienté d'un profil vers un autre.
 *
 * Le profil bloqué est exclu du « Découvrir » du bloqueur et ne peut plus lui envoyer de cœur.
 * L'unicité du couple évite les blocages en double ; les deux suppressions en cascade préservent
 * la cohérence lorsque l'un des profils est supprimé définitivement.
 */
#[ORM\Entity(repositoryClass: BlocageRepository::class)]
#[ORM\UniqueConstraint(name: 'blocage_unique', columns: ['bloqueur_id', 'bloque_id'])]
class Blocage
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private ?Profil $bloqueur = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private ?Profil $bloque = null;

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getBloqueur(): ?Profil
    {
        return $this->bloqueur;
    }

    public function setBloqueur(?Profil $bloqueur): static
    {
        $this->bloqueur = $bloqueur;

        return $this;
    }

    public function getBloque(): ?Profil
    {
        return $this->bloque;
    }

    public function setBloque(?Profil $bloque): static
    {
        $this->bloque = $bloque;

        return $this;
    }
}
