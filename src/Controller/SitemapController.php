<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\Company;
use App\Entity\CompanyStatus;
use App\Entity\Vehicle;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;

final class SitemapController extends AbstractController
{
    #[Route('/sitemap.xml', name: 'sitemap', methods: ['GET'])]
    public function sitemap(EntityManagerInterface $manager): Response
    {
        $now = new \DateTimeImmutable();
        $companies = $manager->createQueryBuilder()
            ->select('company')
            ->from(Company::class, 'company')
            ->where('company.status = :verified AND company.suspensionReason IS NULL')
            ->andWhere('(company.trialEndsAt > :now OR company.paidUntil > :now)')
            ->setParameter('verified', CompanyStatus::Verified)
            ->setParameter('now', $now)
            ->orderBy('company.id', 'DESC')
            ->getQuery()
            ->getResult();
        $vehicles = $manager->createQueryBuilder()
            ->select('vehicle')
            ->from(Vehicle::class, 'vehicle')
            ->join('vehicle.company', 'company')
            ->where("vehicle.published = true AND vehicle.archived = false AND vehicle.maintenance = false
                AND vehicle.moderationHidden = false AND vehicle.saleStatus <> 'sold'")
            ->andWhere('company.status = :verified AND company.suspensionReason IS NULL
                AND (company.trialEndsAt > :now OR company.paidUntil > :now)')
            ->setParameter('verified', CompanyStatus::Verified)
            ->setParameter('now', $now)
            ->orderBy('vehicle.id', 'DESC')
            ->getQuery()
            ->getResult();

        $urls = [$this->generateUrl('catalog_index', [], UrlGeneratorInterface::ABSOLUTE_URL)];
        foreach ($companies as $company) {
            if ($company instanceof Company) {
                $urls[] = $this->generateUrl('catalog_company', ['slug' => $company->slug], UrlGeneratorInterface::ABSOLUTE_URL);
            }
        }
        foreach ($vehicles as $vehicle) {
            if ($vehicle instanceof Vehicle) {
                $urls[] = $this->generateUrl('catalog_vehicle', ['id' => $vehicle->getId()], UrlGeneratorInterface::ABSOLUTE_URL);
            }
        }

        $xml = '<?xml version="1.0" encoding="UTF-8"?>';
        $xml .= '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">';
        foreach ($urls as $url) {
            $xml .= '<url><loc>'.htmlspecialchars($url, ENT_XML1 | ENT_QUOTES, 'UTF-8').'</loc></url>';
        }
        $xml .= '</urlset>';

        return new Response($xml, 200, [
            'Content-Type' => 'application/xml; charset=UTF-8',
            'Cache-Control' => 'public, max-age=3600',
        ]);
    }

    #[Route('/robots.txt', name: 'robots', methods: ['GET'])]
    public function robots(): Response
    {
        $content = implode("\n", [
            'User-agent: *',
            'Disallow: /administration',
            'Disallow: /mes-demandes',
            'Disallow: /entreprises',
            'Disallow: /connexion',
            'Disallow: /inscription',
            'Disallow: /mot-de-passe-oublie',
            'Disallow: /deconnexion',
            '',
            'Sitemap: '.$this->generateUrl('sitemap', [], UrlGeneratorInterface::ABSOLUTE_URL),
            '',
        ]);

        return new Response($content, 200, [
            'Content-Type' => 'text/plain; charset=UTF-8',
            'Cache-Control' => 'public, max-age=3600',
        ]);
    }
}
