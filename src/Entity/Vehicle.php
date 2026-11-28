<?php

declare(strict_types=1);

namespace App\Entity;

use App\Booking\RentalDates;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
class Vehicle
{
    public const TYPES = ['Voiture', 'Moto'];
    public const SALE_STATES = ['available' => 'Disponible', 'reserved' => 'Réservé', 'sold' => 'Vendu'];
    public const MODES = ['location', 'vente', 'location et vente'];

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 16)]
    public private(set) string $type;

    #[ORM\Column(length: 20)]
    public private(set) string $mode;

    #[ORM\Column(length: 80)]
    public private(set) string $brand;

    #[ORM\Column(length: 80)]
    public private(set) string $model;

    #[ORM\Column]
    public private(set) int $year;

    #[ORM\Column(length: 40)]
    public private(set) string $plate;

    #[ORM\Column]
    public private(set) int $mileage;

    #[ORM\Column(type: Types::TEXT)]
    public private(set) string $description;

    #[ORM\Column(nullable: true)]
    public private(set) ?int $dailyRate;

    #[ORM\Column(nullable: true)]
    public private(set) ?int $salePrice;

    #[ORM\Column(nullable: true)]
    public private(set) ?int $weekendRate = null;

    #[ORM\Column(nullable: true)]
    public private(set) ?int $weeklyRate = null;

    #[ORM\Column(nullable: true)]
    public private(set) ?int $includedMileage = null;

    #[ORM\Column(nullable: true)]
    public private(set) ?int $deposit = null;

    #[ORM\Column(type: Types::JSON, options: ['default' => '[]'])]
    public private(set) array $details = [];

    #[ORM\Column(options: ['default' => false])]
    public private(set) bool $maintenance = false;

    #[ORM\Column(options: ['default' => false])]
    public private(set) bool $moderationHidden = false;

    #[ORM\Column]
    public private(set) bool $published = false;

    #[ORM\Column]
    public private(set) bool $archived = false;

    #[ORM\Column(length: 10, options: ['default' => 'available'])]
    public private(set) string $saleStatus = 'available';

    #[ORM\Column(type: Types::JSON)]
    public private(set) array $photos = [];

    public function __construct(
        #[ORM\ManyToOne]
        #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
        public readonly Company $company,
        array $values,
    ) {
        $this->update($values);
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getName(): string
    {
        return $this->brand.' '.$this->model;
    }

    public function update(array $values): void
    {
        if (!in_array($values['type'], self::TYPES, true) || !in_array($values['mode'], self::MODES, true)) {
            throw new \InvalidArgumentException('Choisis le type de véhicule et le type d’annonce.');
        }

        foreach (['brand' => 80, 'model' => 80, 'plate' => 40] as $field => $maxLength) {
            if ($values[$field] === '' || mb_strlen($values[$field]) > $maxLength) {
                throw new \InvalidArgumentException('La marque, le modèle et l’immatriculation doivent être renseignés.');
            }
        }

        $year = self::number($values['year'], 'année', 1950, (int) date('Y') + 1);
        $mileage = self::number($values['mileage'], 'kilométrage', 0, 10_000_000);
        $dailyRate = $values['mode'] === 'vente' ? null : self::number($values['dailyRate'], 'tarif par jour', 1, 100_000_000);
        $salePrice = $values['mode'] === 'location' ? null : self::number($values['salePrice'], 'prix de vente', 1, 2_000_000_000);

        if ($values['description'] === '' || mb_strlen($values['description']) > 2500) {
            throw new \InvalidArgumentException('Ajoute une description de 2 500 caractères maximum.');
        }

        $this->type = $values['type'];
        $this->mode = $values['mode'];
        $this->brand = $values['brand'];
        $this->model = $values['model'];
        $this->plate = $values['plate'];
        $this->description = $values['description'];
        $this->year = $year;
        $this->mileage = $mileage;
        $this->dailyRate = $dailyRate;
        $this->salePrice = $salePrice;
        $this->weekendRate = $dailyRate === null ? null : self::optionalNumber($values['weekendRate'] ?? '', 'tarif week-end', 1, 100_000_000);
        $this->weeklyRate = $dailyRate === null ? null : self::optionalNumber($values['weeklyRate'] ?? '', 'tarif semaine', 1, 100_000_000);
        $this->includedMileage = $dailyRate === null ? null : self::optionalNumber($values['includedMileage'] ?? '', 'kilométrage inclus', 0, 100_000);
        $this->deposit = $dailyRate === null ? null : self::optionalNumber($values['deposit'] ?? '', 'caution indicative', 0, 100_000_000);
        $this->details = [];
        foreach (['fuel', 'transmission', 'color', 'condition'] as $key) {
            $value = $values[$key] ?? '';
            if (mb_strlen($value) > 100) {
                throw new \InvalidArgumentException('Les caractéristiques du véhicule sont limitées à 100 caractères par champ.');
            }
            if ($value !== '') {
                $this->details[$key] = $value;
            }
        }
        $seats = self::optionalNumber($values['seats'] ?? '', 'nombre de places', 1, 80);
        $engine = self::optionalNumber($values['engine'] ?? '', 'cylindrée', 1, 100_000);
        if ($seats !== null) {
            $this->details['seats'] = $seats;
        }
        if ($engine !== null) {
            $this->details['engine'] = $engine;
        }
    }

    public function addPhotos(array $files): void
    {
        if (count($this->photos) + count($files) > 10) {
            throw new \DomainException('Un véhicule peut contenir au maximum dix photos.');
        }

        $this->photos = [...$this->photos, ...$files];
    }

    public function removePhoto(string $photo): void
    {
        $this->photos = array_values(array_diff($this->photos, [$photo]));
        if (count($this->photos) < 3) {
            $this->published = false;
        }
    }

    public function promotePhoto(string $photo): void
    {
        $this->photos = [$photo, ...array_values(array_diff($this->photos, [$photo]))];
    }

    public function movePhoto(string $photo, int $offset): void
    {
        $index = array_search($photo, $this->photos, true);
        $target = $index === false ? false : $index + $offset;
        if ($index === false || !is_int($target) || $target < 0 || $target >= count($this->photos)) {
            throw new \DomainException('Cette photo ne peut pas être déplacée.');
        }

        $photos = $this->photos;
        [$photos[$index], $photos[$target]] = [$photos[$target], $photos[$index]];
        $this->photos = array_values($photos);
    }

    public function publish(\DateTimeImmutable $now): void
    {
        if ($this->archived || $this->maintenance || $this->moderationHidden || $this->saleStatus === 'sold' || !$this->company->isPublicAt($now) || count($this->photos) < 3) {
            throw new \DomainException('La publication exige un accès actif, un véhicule disponible et au moins trois photos.');
        }

        $this->published = true;
    }

    public function hide(): void
    {
        $this->published = false;
    }

    public function archive(): void
    {
        $this->hide();
        $this->archived = true;
    }

    public function changeSaleStatus(string $status): void
    {
        if ($this->salePrice === null || !isset(self::SALE_STATES[$status])) {
            throw new \DomainException('Le véhicule doit être proposé à la vente.');
        }

        $this->saleStatus = $status;
    }

    public function getSaleLabel(): string
    {
        return self::SALE_STATES[$this->saleStatus];
    }

    public function isPublicAt(\DateTimeImmutable $now): bool
    {
        return $this->published && !$this->archived && !$this->maintenance && !$this->moderationHidden && $this->saleStatus !== 'sold' && $this->company->isPublicAt($now);
    }

    public function hideByModeration(): void
    {
        $this->moderationHidden = true;
        $this->hide();
    }

    public function restoreFromModeration(): void
    {
        $this->moderationHidden = false;
    }

    public function setMaintenance(bool $maintenance): void
    {
        $this->maintenance = $maintenance;
    }

    public function estimate(RentalDates $dates): int
    {
        if ($this->dailyRate === null) {
            throw new \DomainException('Ce véhicule n’est pas proposé à la location.');
        }

        $price = 0;
        $day = $dates->from;
        while ($day < $dates->until) {
            $remaining = (int) $day->diff($dates->until)->days;
            if ($remaining >= 7 && $this->weeklyRate !== null) {
                $price += $this->weeklyRate;
                $day = $day->modify('+7 days');
            } elseif ($remaining >= 2 && $day->format('N') === '6' && $this->weekendRate !== null) {
                $price += $this->weekendRate;
                $day = $day->modify('+2 days');
            } else {
                $price += $this->dailyRate;
                $day = $day->modify('+1 day');
            }
        }

        return $price;
    }

    private static function optionalNumber(string $value, string $label, int $min, int $max): ?int
    {
        return $value === '' ? null : self::number($value, $label, $min, $max);
    }

    private static function number(string $value, string $label, int $min, int $max): int
    {
        $number = preg_match('/^[0-9]{1,10}$/D', $value) ? (int) $value : null;
        if ($number === null || $number < $min || $number > $max) {
            throw new \InvalidArgumentException('Vérifie le champ « '.$label.' ».');
        }

        return $number;
    }
}
