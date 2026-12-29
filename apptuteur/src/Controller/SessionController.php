<?php

namespace App\Controller;

use App\Repository\ProfilRepository;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Gère le profil de démonstration courant, sans constituer une authentification.
 */
class SessionController extends AbstractController
{
    /**
     * Liste les profils actifs pouvant être choisis pour la démonstration.
     */
    #[Route('/demo/connexion', name: 'demo_connexion', methods: ['GET'])]
    public function connexion(ProfilRepository $repo): Response
    {
        return $this->render('demo/connexion.html.twig', [
            'profils' => $repo->findBy(['actif' => true], ['pseudo' => 'ASC']),
        ]);
    }

    /**
     * Enregistre le profil choisi après validation du jeton et de son état actif.
     */
    #[Route('/demo/connexion/{id<\d+>}', name: 'demo_choisir', methods: ['POST'])]
    public function choisir(int $id, Request $request, ProfilRepository $repo): Response
    {
        if (!$this->isCsrfTokenValid('demo_choisir', $request->request->get('_token'))) {
            throw $this->createAccessDeniedException('Jeton CSRF invalide.');
        }

        $profil = $repo->find($id);
        if (!$profil || !$profil->isActif()) {
            throw $this->createNotFoundException('Profil introuvable.');
        }

        $session = $request->getSession();
        // Le layout affiche le pseudo, tandis que les contrôleurs rechargent le profil à partir de son identifiant.
        $session->set('profil_id', $profil->getId());
        $session->set('profil_pseudo', $profil->getPseudo());

        $this->addFlash('success', 'Vous naviguez en tant que '.$profil->getPseudo().'.');

        return $this->redirectToRoute('profil_index');
    }

    /**
     * Retire les deux clés de démonstration de la session après validation du jeton.
     */
    #[Route('/demo/deconnexion', name: 'demo_deconnexion', methods: ['POST'])]
    public function deconnexion(Request $request): Response
    {
        if (!$this->isCsrfTokenValid('demo_deconnexion', $request->request->get('_token'))) {
            throw $this->createAccessDeniedException('Jeton CSRF invalide.');
        }

        $session = $request->getSession();
        $session->remove('profil_id');
        $session->remove('profil_pseudo');

        $this->addFlash('success', 'Profil déconnecté. Vous pouvez en choisir un autre.');

        return $this->redirectToRoute('demo_connexion');
    }
}
