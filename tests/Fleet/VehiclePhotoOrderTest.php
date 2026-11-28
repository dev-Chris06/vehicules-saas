<?php

declare(strict_types=1);

namespace App\Tests\Fleet;

use App\Entity\Company;
use App\Entity\Vehicle;
use PHPUnit\Framework\TestCase;

final class VehiclePhotoOrderTest extends TestCase
{
    public function testAPhotoCanBeMovedOneStepAtATime(): void
    {
        $vehicle = $this->vehicle();
        $vehicle->addPhotos(['photo-a', 'photo-b', 'photo-c']);

        $vehicle->movePhoto('photo-b', -1);
        self::assertSame(['photo-b', 'photo-a', 'photo-c'], $vehicle->photos);

        $vehicle->movePhoto('photo-c', -1);
        self::assertSame(['photo-b', 'photo-c', 'photo-a'], $vehicle->photos);

        $vehicle->movePhoto('photo-b', 1);
        self::assertSame(['photo-c', 'photo-b', 'photo-a'], $vehicle->photos);
    }

    public function testAPhotoCannotBeMovedOutsideTheList(): void
    {
        $vehicle = $this->vehicle();
        $vehicle->addPhotos(['photo-a', 'photo-b']);

        $this->expectException(\DomainException::class);
        $vehicle->movePhoto('photo-a', -1);
    }

    public function testAnUnknownPhotoCannotBeMoved(): void
    {
        $vehicle = $this->vehicle();
        $vehicle->addPhotos(['photo-a', 'photo-b']);

        $this->expectException(\DomainException::class);
        $vehicle->movePhoto('photo-inconnue', 1);
    }

    private function vehicle(): Vehicle
    {
        return new Vehicle(new Company('Agence test', 'agence-test', 'Cotonou'), [
            'type' => 'Voiture', 'mode' => 'location', 'brand' => 'Toyota', 'model' => 'Yaris',
            'plate' => 'TEST-01', 'year' => '2024', 'mileage' => '10000', 'dailyRate' => '15000',
            'salePrice' => '', 'description' => 'Véhicule de test.',
        ]);
    }
}
