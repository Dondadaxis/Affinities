<?php

namespace App\Repository;

use App\Entity\Profil;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * @extends ServiceEntityRepository<Profil>
 */
class ProfilRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Profil::class);
    }

    /**
     * Recherche les profils actifs avec des paramètres liés et un tri en liste blanche.
     *
     * @return Profil[]
     */
    public function rechercher(
        string $ville,
        string $pseudo,
        string $tri = 'pseudo',
        string $direction = 'ASC'
    ): array {
        $colonnes = [
            'pseudo' => 'p.pseudo',
            'dateInscription' => 'p.dateInscription',
        ];
        $colonne = $colonnes[$tri] ?? $colonnes['pseudo'];
        $direction = in_array($direction, ['ASC', 'DESC'], true) ? $direction : 'ASC';

        $qb = $this->createQueryBuilder('p')
            ->andWhere('p.actif = :actif')
            ->setParameter('actif', true)
            ->orderBy($colonne, $direction);

        if ($colonne !== 'p.pseudo') {
            $qb->addOrderBy('p.pseudo', 'ASC');
        }

        if ($ville !== '') {
            $qb->andWhere('p.ville = :ville')
                ->setParameter('ville', $ville);
        }

        if ($pseudo !== '') {
            $qb->andWhere('p.pseudo LIKE :pseudo')
                ->setParameter('pseudo', '%'.$pseudo.'%');
        }

        return $qb->getQuery()->getResult();
    }
}
