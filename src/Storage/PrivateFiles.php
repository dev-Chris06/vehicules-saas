<?php

declare(strict_types=1);

namespace App\Storage;

use Aws\Exception\AwsException;
use Aws\S3\S3Client;
use Psr\Http\Message\StreamInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\ResponseHeaderBag;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

final class PrivateFiles
{
    private ?S3Client $client = null;

    public function __construct(
        #[Autowire('%kernel.project_dir%/var/private')] private readonly string $directory,
        #[Autowire('%env(S3_BUCKET)%')] private readonly string $bucket,
        #[Autowire('%env(S3_REGION)%')] private readonly string $region,
        #[Autowire('%env(S3_ENDPOINT)%')] private readonly string $endpoint,
        #[Autowire('%env(bool:S3_PATH_STYLE)%')] private readonly bool $pathStyle,
    ) {
    }

    public function put(string $key, string $source, string $contentType): void
    {
        $path = $this->path($key);
        if ($this->bucket !== '') {
            $this->s3()->putObject([
                'Bucket' => $this->bucket, 'Key' => $key, 'SourceFile' => $source, 'ContentType' => $contentType,
            ]);

            return;
        }

        $parent = dirname($path);
        if (!is_dir($parent) && !@mkdir($parent, 0700, true) && !is_dir($parent)) {
            throw new \RuntimeException('Le stockage privé est indisponible.');
        }

        $temporary = tempnam($parent, '.upload-');
        if ($temporary === false) {
            throw new \RuntimeException('Le fichier ne peut pas être enregistré.');
        }
        try {
            if (!copy($source, $temporary) || !chmod($temporary, 0600) || !rename($temporary, $path)) {
                throw new \RuntimeException('Le fichier ne peut pas être enregistré.');
            }
        } finally {
            if (is_file($temporary)) {
                unlink($temporary);
            }
        }
    }

    public function delete(string $key): void
    {
        $path = $this->path($key);
        if ($this->bucket !== '') {
            $this->s3()->deleteObject(['Bucket' => $this->bucket, 'Key' => $key]);
        } elseif (is_file($path)) {
            unlink($path);
        }
    }

    public function response(string $key, string $contentType, ?string $filename = null, bool $publicCache = false): Response
    {
        $path = $this->path($key);
        $headers = [
            'Content-Type' => $contentType,
            'Cache-Control' => $publicCache ? 'public, max-age=86400, stale-while-revalidate=86400' : 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ];

        if ($this->bucket === '') {
            if (!is_file($path)) {
                throw new NotFoundHttpException();
            }
            $response = new BinaryFileResponse($path, headers: $headers, public: false);
        } else {
            try {
                $object = $this->s3()->getObject(['Bucket' => $this->bucket, 'Key' => $key, '@http' => ['stream' => true]]);
            } catch (AwsException $exception) {
                if ($exception->getStatusCode() === 404) {
                    throw new NotFoundHttpException(previous: $exception);
                }

                throw $exception;
            }

            $body = $object['Body'];
            if (!$body instanceof StreamInterface) {
                throw new \RuntimeException('Le stockage ne renvoie pas de fichier lisible.');
            }
            if (isset($object['ContentLength'])) {
                $headers['Content-Length'] = (string) $object['ContentLength'];
            }
            $response = new StreamedResponse(static function () use ($body): void {
                try {
                    while (!$body->eof()) {
                        echo $body->read(64 * 1024);
                    }
                } finally {
                    $body->close();
                }
            }, headers: $headers);
        }

        if ($filename !== null) {
            $response->headers->set('Content-Disposition', $response->headers->makeDisposition(ResponseHeaderBag::DISPOSITION_ATTACHMENT, $filename));
        }

        return $response;
    }

    private function path(string $key): string
    {
        if (!preg_match('~^(?:company|vehicles)/[a-f0-9]{40}\.(?:pdf|jpg|png|webp)$~D', $key)) {
            throw new \InvalidArgumentException('Clé de fichier invalide.');
        }

        return $this->directory.'/'.$key;
    }

    private function s3(): S3Client
    {
        $config = [
            'version' => 'latest',
            'region' => $this->region,
            'use_path_style_endpoint' => $this->pathStyle,
            'request_checksum_calculation' => 'when_required',
            'response_checksum_validation' => 'when_required',
            'http' => ['connect_timeout' => 5, 'timeout' => 20],
        ];
        if ($this->endpoint !== '') {
            $config['endpoint'] = $this->endpoint;
        }

        return $this->client ??= new S3Client($config);
    }
}
