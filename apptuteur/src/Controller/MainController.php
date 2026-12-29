<?php

namespace App\Controller;

use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

class MainController extends AbstractController
{
    #[Route('/', name: 'main_index', methods: ['GET'])]
    #[Route('/index', name: 'main_index_alias', methods: ['GET'])]
    public function index(): Response
    {
        return $this->render('main/index.html.twig');
    }

    #[Route('/bonjour/{nom}', name: 'bonjour', defaults: ['nom' => 'Inconnu'], methods: ['GET'])]
    public function bonjour(string $nom): Response
    {
        return $this->render('main/bonjour.html.twig', [
            'nom' => $nom,
        ]);
    }
}
