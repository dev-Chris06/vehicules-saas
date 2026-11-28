<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\AuditLog;
use App\Entity\Booking;
use App\Entity\BookingDocument;
use App\Entity\BookingStatus;
use App\Entity\CompanyRole;
use App\Entity\User;
use App\Identity\IdentityDocuments;
use App\Repository\MembershipRepository;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Attribute\CurrentUser;

final class BookingDocumentsController extends AbstractController
{
    public function __construct(
        private readonly EntityManagerInterface $manager,
        private readonly MembershipRepository $memberships,
        private readonly IdentityDocuments $storage,
    ) {
    }

    #[Route('/mes-demandes/{id}/documents', name: 'client_documents', requirements: ['id' => '\d+'], methods: ['GET', 'POST'])]
    public function upload(int $id, Request $request, #[CurrentUser] User $user): Response
    {
        $booking = $this->manager->getRepository(Booking::class)->findOneBy(['id' => $id, 'client' => $user]);
        if (!$booking instanceof Booking) {
            throw $this->createNotFoundException();
        }

        $canUpload = $this->canUpload($booking);
        if ($request->isMethod('POST')) {
            if (!$canUpload || !$this->isCsrfTokenValid('booking_document_'.$id, $request->request->getString('_csrf_token'))) {
                throw $this->createAccessDeniedException();
            }

            $file = $request->files->get('document');
            $kind = $request->request->getString('kind');
            if ($request->request->getString('consent') !== 'yes' || !$file instanceof UploadedFile || !isset(BookingDocument::KINDS[$kind])) {
                $this->addFlash('error', 'Choisis un document et confirme son partage avec l’entreprise.');

                return $this->redirectToRoute('client_documents', ['id' => $id], 303);
            }

            $saved = null;
            try {
                $this->manager->wrapInTransaction(function (EntityManagerInterface $em) use ($booking, $file, $kind, &$saved): void {
                    $em->refresh($booking->vehicle->company, LockMode::PESSIMISTIC_READ);
                    $em->refresh($booking, LockMode::PESSIMISTIC_WRITE);
                    if (!$this->canUpload($booking)) {
                        throw $this->createAccessDeniedException();
                    }
                    $saved = $this->storage->save($file);
                    $em->persist(new BookingDocument($booking, $kind, $saved['name']));
                });
                $this->addFlash('notice', 'Document enregistré.');
            } catch (\Throwable $exception) {
                if ($saved !== null) {
                    $this->storage->remove($saved['name']);
                }
                if ($exception instanceof UniqueConstraintViolationException) {
                    $this->addFlash('error', 'Ce type de document a déjà été déposé.');
                } elseif ($exception instanceof \InvalidArgumentException) {
                    $this->addFlash('error', $exception->getMessage());
                } else {
                    throw $exception;
                }
            }

            return $this->redirectToRoute('client_documents', ['id' => $id], 303);
        }

        $documents = $this->manager->getRepository(BookingDocument::class)->findBy(['booking' => $booking], ['id' => 'DESC']);
        $kinds = BookingDocument::KINDS;
        foreach ($documents as $document) {
            unset($kinds[$document->kind]);
        }

        return $this->render('booking/documents.html.twig', compact('booking', 'documents', 'canUpload', 'kinds'));
    }

    #[Route('/mes-demandes/documents/{id}', name: 'client_document_download', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function downloadClient(int $id, #[CurrentUser] User $user): Response
    {
        $document = $this->manager->find(BookingDocument::class, $id);
        if ($document?->booking->client?->getId() !== $user->getId()) {
            throw $this->createNotFoundException();
        }

        $this->manager->persist(new AuditLog($user, 'download_booking_document', 'booking_document', $id));
        $this->manager->flush();

        return $this->download($document);
    }

    #[Route('/entreprises/{slug}/reservations/{id}/documents', name: 'company_booking_documents', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function company(string $slug, int $id, #[CurrentUser] User $user): Response
    {
        $membership = $this->memberships->forUserAndCompanySlug($user, $slug);
        $booking = $this->manager->find(Booking::class, $id);
        if ($membership === null || $membership->role === CompanyRole::Agent || $booking?->vehicle->company->getId() !== $membership->company->getId()) {
            throw $this->createNotFoundException();
        }

        $documents = $this->manager->getRepository(BookingDocument::class)->findBy(['booking' => $booking], ['id' => 'DESC']);

        return $this->render('booking/documents.html.twig', ['booking' => $booking, 'documents' => $documents, 'canUpload' => false, 'kinds' => [], 'companyView' => true]);
    }

    #[Route('/entreprises/{slug}/documents/{id}', name: 'company_document_download', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function downloadCompany(string $slug, int $id, #[CurrentUser] User $user): Response
    {
        $membership = $this->memberships->forUserAndCompanySlug($user, $slug);
        $document = $this->manager->find(BookingDocument::class, $id);
        if ($membership === null || $membership->role === CompanyRole::Agent || $document?->booking->vehicle->company->getId() !== $membership->company->getId()) {
            throw $this->createNotFoundException();
        }

        $this->manager->persist(new AuditLog($user, 'download_booking_document', 'booking_document', $id));
        $this->manager->flush();

        return $this->download($document);
    }

    private function canUpload(Booking $booking): bool
    {
        return in_array($booking->getStatus(), [BookingStatus::Accepted, BookingStatus::Ongoing], true)
            && $booking->vehicle->company->isPublicAt(new \DateTimeImmutable());
    }

    private function download(BookingDocument $document): Response
    {
        return $this->storage->download($document->storageKey, 'document-'.$document->kind);
    }
}
