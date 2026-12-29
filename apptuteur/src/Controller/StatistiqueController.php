<?php

namespace App\Controller;

use App\Repository\CoeurRepository;
use App\Repository\ProfilRepository;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Agrège les indicateurs portant sur les profils et les cœurs.
 */
class StatistiqueController extends AbstractController
{
    /**
     * Transmet à la vue les compteurs globaux et les classements par ville et par popularité.
     */
    #[Route('/statistiques', name: 'stats_index', methods: ['GET'])]
    public function index(ProfilRepository $profilRepo, CoeurRepository $coeurRepo): Response
    {
        return $this->render('statistique/index.html.twig', [
            'profilsActifs' => $profilRepo->count(['actif' => true]),
            'totalCoeurs' => $coeurRepo->count([]),
            'villes' => $profilRepo->compterParVille(),
            'plusAimes' => $coeurRepo->lesPlusAimes(),
        ]);
    }
}
