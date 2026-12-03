<?php

namespace App\Controller;

use App\Entity\Livre;
use App\Entity\Reservation;
use App\Entity\User;
use App\Repository\ReservationRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

final class ReservationController extends AbstractController
{
    // Afficher les réservations de l'étudiant connecté
    #[Route('/mes-reservations', name: 'app_reservation_index', methods: ['GET'])]
    public function index(ReservationRepository $reservationRepository): Response
    {
        $this->denyAccessUnlessGranted('ROLE_ETUDIANT');

        /** @var User $etudiant */
        $etudiant = $this->getUser();

        $reservations = $reservationRepository->findBy(
            ['etudiant' => $etudiant],
            ['dateReservation' => 'DESC']
        );

        return $this->render('reservation/index.html.twig', [
            'reservations' => $reservations,
        ]);
    }

    // Créer une réservation
    #[Route('/reservation/livre/{id}', name: 'app_reservation_create', methods: ['POST'])]
    public function create(
        Request $request,
        Livre $livre,
        ReservationRepository $reservationRepository,
        EntityManagerInterface $entityManager
    ): Response {
        $this->denyAccessUnlessGranted('ROLE_ETUDIANT');

        if (!$this->isCsrfTokenValid(
            'reserve'.$livre->getId(),
            $request->request->get('_token')
        )) {
            throw $this->createAccessDeniedException('Jeton CSRF invalide.');
        }

        /** @var User $etudiant */
        $etudiant = $this->getUser();

        if ($livre->getQuantite() <= 0) {
            $this->addFlash('danger', 'Ce livre n’est pas disponible.');
            return $this->redirectToRoute('app_livre_index');
        }

        $maintenant = new \DateTimeImmutable();

        $ancienneReservation = $reservationRepository->findOneBy([
            'etudiant' => $etudiant,
            'livre' => $livre,
            'statut' => 'en_attente',
        ]);

        if (
            $ancienneReservation !== null
            && $ancienneReservation->getDateExpiration() > $maintenant
        ) {
            $this->addFlash('warning', 'Tu as déjà réservé ce livre.');
            return $this->redirectToRoute('app_livre_index');
        }

        $reservation = new Reservation();
        $reservation->setDateReservation($maintenant);
        $reservation->setDateExpiration($maintenant->modify('+24 hours'));
        $reservation->setStatut('en_attente');
        $reservation->setEtudiant($etudiant);
        $reservation->setLivre($livre);

        $entityManager->persist($reservation);
        $entityManager->flush();

        $this->addFlash('success', 'Livre réservé avec succès pendant 24 heures.');

        return $this->redirectToRoute('app_livre_index');
    }
}
