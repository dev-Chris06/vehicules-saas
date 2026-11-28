<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\Company;
use App\Entity\Membership;
use App\Entity\User;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/** @extends ServiceEntityRepository<Membership> */
final class MembershipRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Membership::class);
    }

    /** @return list<Membership> */
    public function forUser(User $user): array
    {
        return $this->createQueryBuilder('membership')
            ->addSelect('company')
            ->innerJoin('membership.company', 'company')
            ->andWhere('membership.user = :user')
            ->setParameter('user', $user)
            ->orderBy('company.name', 'ASC')
            ->getQuery()
            ->getResult();
    }

    /** @return list<Membership> */
    public function forCompany(Company $company): array
    {
        return $this->createQueryBuilder('membership')
            ->addSelect('account')->join('membership.user', 'account')
            ->where('membership.company = :company')->setParameter('company', $company)
            ->orderBy('account.name', 'ASC')->getQuery()->getResult();
    }

    public function forUserAndCompanySlug(User $user, string $slug): ?Membership
    {
        return $this->createQueryBuilder('membership')
            ->addSelect('company')
            ->innerJoin('membership.company', 'company')
            ->andWhere('membership.user = :user')
            ->andWhere('company.slug = :slug')
            ->setParameter('user', $user)
            ->setParameter('slug', $slug)
            ->getQuery()
            ->getOneOrNullResult();
    }
}
