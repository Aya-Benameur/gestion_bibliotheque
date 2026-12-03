<?php

namespace App\Controller;

use App\Service\AgentBibliotheque;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

class ChatbotController extends AbstractController
{
    #[Route('/chatbot', name: 'app_chatbot', methods: ['GET', 'POST'])]
    public function index(
        Request $request,
        AgentBibliotheque $agent
    ): Response {

        $question = '';
        $reponse = null;

        // Vérifier si le formulaire a été envoyé
        if ($request->isMethod('POST')) {

            // Récupérer la question saisie par l'étudiant
            $question = trim(
                (string) $request->request->get('question', '')
            );

            // Vérifier que la question n'est pas vide
            if ($question !== '') {

                // Envoyer la question au service
                $reponse = $agent->repondre($question);
            }
        }

        // Envoyer les données à la page Twig
        return $this->render('chatbot/index.html.twig', [
            'question' => $question,
            'reponse' => $reponse,
        ]);
    }
}
