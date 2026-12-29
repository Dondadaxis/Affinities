<?php

namespace App\Controller;

use App\Service\TuteurProvider;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

class FormController extends AbstractController
{
    private const CIVILITES = [
        'madame' => 'Madame',
        'monsieur' => 'Monsieur',
        'autre' => 'Autre',
    ];

    private const SECTEURS = [
        'informatique' => 'Informatique',
        'finance' => 'Finance',
        'sante' => 'Santé',
        'industrie' => 'Industrie',
        'autre' => 'Autre',
    ];

    private const LANGUES = [
        'fr' => 'Français',
        'en' => 'Anglais',
        'es' => 'Espagnol',
        'de' => 'Allemand',
    ];

    #[Route('/tuteurs/nouveau', name: 'tuteur_nouveau', methods: ['GET'])]
    public function nouveau(TuteurProvider $provider): Response
    {
        return $this->renderFormulaire([], [], $provider);
    }

    #[Route('/tuteurs/enregistrer', name: 'tuteur_enregistrer', methods: ['POST'])]
    public function enregistrer(Request $request, TuteurProvider $provider): Response
    {
        if (!$this->isCsrfTokenValid('tuteur_enregistrer', $request->request->get('_token'))) {
            throw $this->createAccessDeniedException('Jeton CSRF invalide.');
        }

        $valeurs = $this->lireValeurs($request);
        $erreurs = $this->valider($valeurs);

        if ($erreurs !== []) {
            return $this->renderFormulaire($valeurs, $erreurs, $provider);
        }

        // Le TP4 valide le formulaire sans persistance ; Doctrine est introduit au TP5.
        $this->addFlash('success', sprintf(
            'Le formulaire de %s %s a été validé.',
            $valeurs['prenom'],
            $valeurs['nom']
        ));

        return $this->redirectToRoute('tuteur_index');
    }

    private function renderFormulaire(array $valeurs, array $erreurs, TuteurProvider $provider): Response
    {
        return $this->render('form/nouveau.html.twig', [
            'valeurs' => $valeurs,
            'erreurs' => $erreurs,
            'civilites' => self::CIVILITES,
            'secteurs' => self::SECTEURS,
            'competences' => $provider->getCompetences(),
            'langues' => self::LANGUES,
        ]);
    }

    private function lireValeurs(Request $request): array
    {
        return [
            'civilite' => trim((string) $request->request->get('civilite', '')),
            'nom' => trim((string) $request->request->get('nom', '')),
            'prenom' => trim((string) $request->request->get('prenom', '')),
            'email' => trim((string) $request->request->get('email', '')),
            'telephone' => trim((string) $request->request->get('telephone', '')),
            'entreprise' => trim((string) $request->request->get('entreprise', '')),
            'secteur' => trim((string) $request->request->get('secteur', '')),
            'competences' => $this->lireListe($request, 'competences'),
            'langues' => $this->lireListe($request, 'langues'),
        ];
    }

    private function lireListe(Request $request, string $cle): array
    {
        return array_values(array_filter($request->request->all($cle), 'is_string'));
    }

    private function valider(array $valeurs): array
    {
        $erreurs = [];

        foreach (['nom', 'prenom', 'email', 'entreprise'] as $champ) {
            if ($valeurs[$champ] === '') {
                $erreurs[] = sprintf('Le champ %s est obligatoire.', $champ);
            }
        }

        if ($valeurs['email'] !== '' && filter_var($valeurs['email'], FILTER_VALIDATE_EMAIL) === false) {
            $erreurs[] = 'Adresse email invalide.';
        }
        if (!array_key_exists($valeurs['civilite'], self::CIVILITES)) {
            $erreurs[] = 'Civilité invalide.';
        }
        if (!array_key_exists($valeurs['secteur'], self::SECTEURS)) {
            $erreurs[] = 'Secteur invalide.';
        }
        if ($valeurs['competences'] === [] || array_diff($valeurs['competences'], array_keys(TuteurProvider::COMPETENCES)) !== []) {
            $erreurs[] = 'Sélectionnez au moins une compétence valide.';
        }
        if ($valeurs['langues'] === [] || array_diff($valeurs['langues'], array_keys(self::LANGUES)) !== []) {
            $erreurs[] = 'Sélectionnez au moins une langue valide.';
        }

        return $erreurs;
    }
}
