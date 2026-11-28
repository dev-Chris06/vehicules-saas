<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\AuditLog;
use App\Entity\CompanyRole;
use App\Entity\User;
use App\Repository\MembershipRepository;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\ResponseHeaderBag;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;

final class CompanyExportController extends AbstractController
{
    #[Route('/entreprises/{slug}/export/{dataset}', name: 'company_export', requirements: ['dataset' => 'parc|reservations'], methods: ['GET'])]
    public function export(string $slug, string $dataset, #[CurrentUser] User $user, MembershipRepository $memberships, Connection $connection, EntityManagerInterface $manager): StreamedResponse
    {
        $membership = $memberships->forUserAndCompanySlug($user, $slug);
        if ($membership?->role !== CompanyRole::Owner) {
            throw $this->createNotFoundException();
        }

        $companyId = $membership->company->getId();
        $manager->persist(new AuditLog($user, 'export_'.$dataset, 'company', (int) $companyId));
        $manager->flush();
        $response = new StreamedResponse(static function () use ($connection, $companyId, $dataset): void {
            if ($dataset === 'parc') {
                $headers = ['Marque', 'Modèle', 'Année', 'Immatriculation', 'Kilométrage', 'Mode', 'Tarif journalier', 'Prix de vente'];
                $query = 'SELECT brand, model, year, plate, mileage, mode, daily_rate, sale_price FROM vehicle WHERE company_id = ? ORDER BY id';
            } else {
                $headers = ['Véhicule', 'Date de départ', 'Date de retour', 'Statut', 'Estimation FCFA'];
                $query = "SELECT CONCAT(v.brand, ' ', v.model), b.starts_on, b.ends_on,
                          CASE WHEN b.status = 'sent' AND b.expires_at <= NOW() THEN 'expired' ELSE b.status END,
                          b.estimated_price FROM vehicle_booking b JOIN vehicle v ON b.vehicle_id = v.id
                          WHERE v.company_id = ? ORDER BY b.id";
            }
            $stream = fopen('php://output', 'wb');
            fwrite($stream, "\xEF\xBB\xBF");
            fputcsv($stream, $headers, ';', '"', '');
            foreach ($connection->executeQuery($query, [$companyId])->iterateNumeric() as $row) {
                $cells = array_map(static function (mixed $value): mixed {
                    return is_string($value) && preg_match('/^[\s\p{C}]*[=+@-]/u', $value) ? "'".$value : $value;
                }, $row);
                fputcsv($stream, $cells, ';', '"', '');
            }
            fclose($stream);
        }, headers: ['Content-Type' => 'text/csv; charset=UTF-8', 'Cache-Control' => 'private, no-store']);
        $response->headers->set('Content-Disposition', $response->headers->makeDisposition(ResponseHeaderBag::DISPOSITION_ATTACHMENT, $dataset.'-'.$slug.'.csv'));

        return $response;
    }
}
