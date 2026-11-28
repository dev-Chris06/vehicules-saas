<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\Booking;
use App\Entity\CompanyRole;
use App\Entity\User;
use App\Entity\Vehicle;
use App\Repository\MembershipRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;

final class CalendarController extends AbstractController
{
    #[Route('/entreprises/{slug}/planning', name: 'company_calendar', methods: ['GET'])]
    public function calendar(string $slug, Request $request, #[CurrentUser] User $user, MembershipRepository $memberships, EntityManagerInterface $manager): Response
    {
        $membership = $memberships->forUserAndCompanySlug($user, $slug);
        if ($membership === null || $membership->role === CompanyRole::Agent) {
            throw $this->createNotFoundException();
        }
        $company = $membership->company;
        $month = $request->query->getString('month');
        $zone = new \DateTimeZone('Africa/Porto-Novo');
        $start = \DateTimeImmutable::createFromFormat('!Y-m', $month, $zone);
        if ($start === false || $start->format('Y-m') !== $month) {
            $start = new \DateTimeImmutable('first day of this month midnight', $zone);
        }
        $end = $start->modify('+1 month');
        $vehicles = $manager->getRepository(Vehicle::class)->findBy(['company' => $company, 'archived' => false], ['id' => 'ASC']);
        $bookings = $manager->createQueryBuilder()->select('b', 'v')->from(Booking::class, 'b')->join('b.vehicle', 'v')
            ->where('v.company = :company AND v.archived = false AND b.status IN (:statuses) AND b.startsOn < :end AND b.endsOn > :start')
            ->setParameter('company', $company)->setParameter('statuses', array_column(Booking::OCCUPIES_DATES, 'value'))
            ->setParameter('start', $start, 'date_immutable')->setParameter('end', $end, 'date_immutable')
            ->getQuery()->getResult();

        $occupied = [];
        foreach ($bookings as $booking) {
            $first = max(1, $booking->startsOn->format('Y-m') === $start->format('Y-m') ? (int) $booking->startsOn->format('j') : 1);
            $last = $booking->endsOn->format('Y-m') === $start->format('Y-m') ? (int) $booking->endsOn->format('j') - 1 : (int) $start->format('t');
            for ($day = $first; $day <= $last; ++$day) {
                $occupied[$booking->vehicle->getId()][$day] = $booking->getStatus()->label();
            }
        }

        return $this->render('booking/calendar.html.twig', compact('company', 'start', 'end', 'vehicles', 'occupied'));
    }
}
