<?php

namespace App\Controller;

use App\Entity\Emprunt;
use App\Repository\EmpruntRepository;
use App\Repository\ReservationRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

final class EmpruntController extends AbstractController
{
    // Afficher les emprunts et les réservations valides
    #[Route('/emprunt', name: 'app_emprunt_index', methods: ['GET'])]
    public function index(
        EmpruntRepository $empruntRepository,
        ReservationRepository $reservationRepository
    ): Response {
        $this->denyAccessUnlessGranted('ROLE_AGENT');

        return $this->render('emprunt/index.html.twig', [
            'emprunts' => $empruntRepository->findBy(
                [],
                ['dateEmprunt' => 'DESC']
            ),
            'reservations' => $reservationRepository->findReservationsValides(),
        ]);
    }

    // Transformer une réservation en emprunt
    #[Route('/emprunt/reservation/{id}', name: 'app_emprunt_create', methods: ['POST'])]
    public function create(
        int $id,
        Request $request,
        ReservationRepository $reservationRepository,
        EntityManagerInterface $entityManager
    ): Response {
        $this->denyAccessUnlessGranted('ROLE_AGENT');

        $reservation = $reservationRepository->find($id);

        if (!$reservation) {
            throw $this->createNotFoundException('Réservation introuvable.');
        }

        if (!$this->isCsrfTokenValid(
            'emprunt' . $reservation->getId(),
            $request->request->get('_token')
        )) {
            throw $this->createAccessDeniedException('Jeton CSRF invalide.');
        }

        if (
            $reservation->getStatut() !== 'en_attente' ||
            $reservation->getDateExpiration() <= new \DateTimeImmutable()
        ) {
            $this->addFlash('warning', 'Cette réservation n’est plus valide.');

            return $this->redirectToRoute('app_emprunt_index');
        }

        $livre = $reservation->getLivre();

        if ($livre->getQuantite() <= 0) {
            $this->addFlash('danger', 'Ce livre n’est plus disponible.');

            return $this->redirectToRoute('app_emprunt_index');
        }

        $emprunt = new Emprunt();

        $dateEmprunt = new \DateTimeImmutable();

        $emprunt->setDateEmprunt($dateEmprunt);
        $emprunt->setDateRetourPrevue(
            $dateEmprunt->modify('+14 days')
        );
        $emprunt->setStatut('en_cours');
        $emprunt->setEtudiant($reservation->getEtudiant());
        $emprunt->setLivre($livre);

        // Diminuer la quantité disponible
        $livre->setQuantite($livre->getQuantite() - 1);

        // Marquer la réservation comme empruntée
        $reservation->setStatut('empruntee');

        $entityManager->persist($emprunt);
        $entityManager->flush();

        $this->addFlash('success', 'Emprunt enregistré avec succès.');

        return $this->redirectToRoute('app_emprunt_index');
    }

    // Enregistrer le retour d'un livre
    #[Route('/emprunt/retour/{id}', name: 'app_emprunt_retour', methods: ['POST'])]
    public function retour(
        int $id,
        Request $request,
        EmpruntRepository $empruntRepository,
        EntityManagerInterface $entityManager
    ): Response {
        $this->denyAccessUnlessGranted('ROLE_AGENT');

        $emprunt = $empruntRepository->find($id);

        if (!$emprunt) {
            throw $this->createNotFoundException('Emprunt introuvable.');
        }

        if (!$this->isCsrfTokenValid(
            'retour' . $emprunt->getId(),
            $request->request->get('_token')
        )) {
            throw $this->createAccessDeniedException('Jeton CSRF invalide.');
        }

        if ($emprunt->getStatut() !== 'en_cours') {
            $this->addFlash('warning', 'Cet emprunt est déjà retourné.');

            return $this->redirectToRoute('app_emprunt_index');
        }

        // Enregistrer la date réelle du retour
        $emprunt->setDateRetourEffective(new \DateTimeImmutable());

        // Changer le statut
        $emprunt->setStatut('rendu');

        // Réaugmenter la quantité disponible
        $livre = $emprunt->getLivre();
        $livre->setQuantite($livre->getQuantite() + 1);

        $entityManager->flush();

        $this->addFlash('success', 'Retour du livre enregistré avec succès.');

        return $this->redirectToRoute('app_emprunt_index');
    }
}
