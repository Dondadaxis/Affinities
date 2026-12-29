<?php

namespace App\Controller;

use App\Service\TuteurProvider;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

class SujetController extends AbstractController
{
    #[Route('/sujets', name: 'sujet_index', methods: ['GET'])]
    public function index(Request $request, TuteurProvider $provider): Response
    {
        $tuteurs = $provider->findAll();
        $sujets = [];

        foreach ($tuteurs as $tuteur) {
            foreach ($tuteur['etudiants'] as $etudiant) {
                $sujets[] = [
                    'sujet' => $etudiant['sujet'],
                    'etudiant' => $etudiant['prenom'].' '.$etudiant['nom'],
                    'tuteur' => $tuteur['prenom'].' '.$tuteur['nom'],
                    'entreprise' => $tuteur['entreprise'],
                    'tuteurId' => $tuteur['id'],
                ];
            }
        }

        $entreprise = trim((string) $request->query->get('entreprise', ''));
        if ($entreprise !== '') {
            $sujets = array_values(array_filter(
                $sujets,
                static fn (array $sujet): bool => $sujet['entreprise'] === $entreprise
            ));
        }

        usort($sujets, static fn (array $a, array $b): int => strcmp($a['sujet'], $b['sujet']));

        $entreprises = array_values(array_unique(array_column($tuteurs, 'entreprise')));
        sort($entreprises);

        return $this->render('sujet/index.html.twig', [
            'sujets' => $sujets,
            'entreprise' => $entreprise,
            'entreprises' => $entreprises,
        ]);
    }
}
