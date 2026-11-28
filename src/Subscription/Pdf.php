<?php

declare(strict_types=1);

namespace App\Subscription;

use Dompdf\Dompdf;
use Dompdf\Options;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\ResponseHeaderBag;
use Twig\Environment;

final class Pdf
{
    public function __construct(private readonly Environment $twig)
    {
    }

    public function download(string $template, array $context, string $filename): Response
    {
        $options = new Options([
            'defaultFont' => 'DejaVu Sans',
            'isRemoteEnabled' => false,
            'isPhpEnabled' => false,
            'isJavascriptEnabled' => false,
        ]);
        $renderer = new Dompdf($options);
        $renderer->loadHtml($this->twig->render($template, $context), 'UTF-8');
        $renderer->setPaper('A4');
        $renderer->render();

        $response = new Response($renderer->output(), headers: ['Content-Type' => 'application/pdf', 'Cache-Control' => 'private, no-store']);
        $response->headers->set('Content-Disposition', $response->headers->makeDisposition(ResponseHeaderBag::DISPOSITION_ATTACHMENT, $filename));

        return $response;
    }
}
