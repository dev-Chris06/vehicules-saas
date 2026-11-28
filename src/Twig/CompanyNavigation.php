<?php

declare(strict_types=1);

namespace App\Twig;

use App\Entity\Membership;
use App\Entity\User;
use App\Repository\MembershipRepository;
use Twig\Extension\AbstractExtension;
use Twig\TwigFunction;

final class CompanyNavigation extends AbstractExtension
{
    public function __construct(private readonly MembershipRepository $memberships)
    {
    }

    public function getFunctions(): array
    {
        return [new TwigFunction('company_membership', $this->membership(...))];
    }

    public function membership(?User $user, ?string $slug): ?Membership
    {
        return $user === null || $slug === null ? null : $this->memberships->forUserAndCompanySlug($user, $slug);
    }
}
