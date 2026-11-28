<?php

namespace App;

use Symfony\Bundle\FrameworkBundle\Kernel\MicroKernelTrait;
use Symfony\Component\HttpKernel\Kernel as BaseKernel;

class Kernel extends BaseKernel
{
    use MicroKernelTrait;

    public function boot(): void
    {
        date_default_timezone_set('Africa/Porto-Novo');
        parent::boot();

        if ($this->environment === 'prod' && trim((string) $this->container?->getParameter('kernel.secret')) === '') {
            throw new \RuntimeException('APP_SECRET doit être défini en production.');
        }
    }
}
