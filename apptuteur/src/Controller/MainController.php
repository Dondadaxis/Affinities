<?php

namespace App\Controller;

use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Présente la page d'accueil de l'application.
 */
class MainController extends AbstractController
{
    /**
     * Affiche l'accueil sans dépendre du profil de démonstration courant.
     */
    #[Route('/', name: 'main_index', methods: ['GET'])]
    public function index(): Response
    {
        return $this->render('main/index.html.twig');
    }
}
