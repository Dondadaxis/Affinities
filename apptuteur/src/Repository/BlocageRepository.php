<?php

namespace App\Repository;

use App\Entity\Blocage;
use App\Entity\Profil;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Blocage>
 */
class BlocageRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Blocage::class);
    }

    /**
     * Indique si $bloqueur a bloqué $bloque, sans présumer d'un blocage réciproque.
     */
    public function aBloque(Profil $bloqueur, Profil $bloque): bool
    {
        return $this->findOneBy(['bloqueur' => $bloqueur, 'bloque' => $bloque]) !== null;
    }

    /**
     * Retourne les identifiants des profils bloqués par $bloqueur pour les exclure de « Découvrir ».
     *
     * @return int[]
     */
    public function findIdsBloques(Profil $bloqueur): array
    {
        $ids = $this->createQueryBuilder('b')
            ->select('IDENTITY(b.bloque)')
            ->andWhere('b.bloqueur = :bloqueur')
            ->setParameter('bloqueur', $bloqueur)
            ->getQuery()
            ->getSingleColumnResult();

        return array_map(static fn (mixed $id): int => (int) $id, $ids);
    }
}
