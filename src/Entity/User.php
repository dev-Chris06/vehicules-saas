<?php

declare(strict_types=1);

namespace App\Entity;

use App\Identity\PhoneNumber;
use App\Repository\UserRepository;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Security\Core\User\PasswordAuthenticatedUserInterface;
use Symfony\Component\Security\Core\User\UserInterface;

#[ORM\Entity(repositoryClass: UserRepository::class)]
#[ORM\Table(name: 'app_user')]
class User implements UserInterface, PasswordAuthenticatedUserInterface
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 254, unique: true, nullable: true)]
    private ?string $email;

    #[ORM\Column(length: 16, unique: true, nullable: true)]
    private ?string $phone;

    #[ORM\Column(nullable: true)]
    private ?\DateTimeImmutable $phoneVerifiedAt = null;

    public function __construct(
        #[ORM\Column(length: 150)]
        private string $name,
        #[ORM\Column(length: 255)]
        private string $password,
        ?string $email = null,
        ?string $phone = null,
        #[ORM\Column]
        private bool $platformAdministrator = false,
    ) {
        if (trim($name) === '' || mb_strlen($name) > 150) {
            throw new \InvalidArgumentException('Le nom doit contenir entre 1 et 150 caractères.');
        }

        $this->email = $email === null ? null : mb_strtolower(trim($email));
        $this->phone = $phone === null ? null : PhoneNumber::normalize($phone);

        if ($this->email === null && $this->phone === null) {
            throw new \InvalidArgumentException('Le compte doit avoir une adresse e-mail ou un téléphone.');
        }

        if ($this->email !== null && (strlen($this->email) > 254 || !filter_var($this->email, FILTER_VALIDATE_EMAIL))) {
            throw new \InvalidArgumentException('Adresse e-mail invalide.');
        }
    }

    public function getEmail(): ?string
    {
        return $this->email;
    }

    public function updateProfile(string $name, ?string $email): void
    {
        $name = trim($name);
        $email = $email === null ? null : mb_strtolower(trim($email));
        $email = $email === '' ? null : $email;
        if ($name === '' || mb_strlen($name) > 150) {
            throw new \InvalidArgumentException('Le nom doit contenir entre 1 et 150 caractères.');
        }
        if ($email === null && $this->phone === null) {
            throw new \InvalidArgumentException('Un téléphone ou une adresse e-mail est requis.');
        }
        if ($email !== null && (strlen($email) > 254 || !filter_var($email, FILTER_VALIDATE_EMAIL))) {
            throw new \InvalidArgumentException('Adresse e-mail invalide.');
        }

        $this->name = $name;
        $this->email = $email;
    }

    public function getPhone(): ?string
    {
        return $this->phone;
    }

    public function getName(): string
    {
        return $this->name;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getUserIdentifier(): string
    {
        // Le téléphone reste stable lorsque l’adresse e-mail est modifiée.
        return $this->phone ?? $this->email;
    }

    public function getPassword(): string
    {
        return $this->password;
    }

    public function replacePasswordHash(string $passwordHash): void
    {
        $this->password = $passwordHash;
    }

    public function getRoles(): array
    {
        return $this->platformAdministrator ? ['ROLE_USER', 'ROLE_PLATFORM_ADMIN'] : ['ROLE_USER'];
    }

    public function eraseCredentials(): void
    {
    }

    public function verifyPhone(\DateTimeImmutable $at): void
    {
        if ($this->phone === null) {
            throw new \LogicException('Un numéro est requis pour la vérification.');
        }

        $this->phoneVerifiedAt ??= $at;
    }

    public function hasVerifiedPhone(): bool
    {
        return $this->phoneVerifiedAt !== null;
    }
}
