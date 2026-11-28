<?php

declare(strict_types=1);

namespace App\Identity;

use App\Storage\PrivateFiles;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\Response;

final class IdentityDocuments
{
    public const EXTENSIONS = ['application/pdf' => 'pdf', 'image/jpeg' => 'jpg', 'image/png' => 'png'];

    public function __construct(private readonly PrivateFiles $files)
    {
    }

    /** @return array{name: string, digest: string} */
    public function save(UploadedFile $file): array
    {
        if (!$file->isValid() || $file->getSize() > 8 * 1024 * 1024 || $file->getSize() === 0) {
            throw new \InvalidArgumentException('Choisis un document de 8 Mo maximum.');
        }

        $mime = (new \finfo(FILEINFO_MIME_TYPE))->file($file->getPathname());
        if (!isset(self::EXTENSIONS[$mime])) {
            throw new \InvalidArgumentException('Formats acceptés pour la pièce d’identité : PDF, JPEG ou PNG.');
        }

        $digest = hash_file('sha256', $file->getPathname());
        if ($digest === false) {
            throw new \RuntimeException('Le document ne peut pas être lu.');
        }

        $name = bin2hex(random_bytes(20)).'.'.self::EXTENSIONS[$mime];
        $this->files->put('company/'.$name, $file->getPathname(), $mime);

        return ['name' => $name, 'digest' => $digest];
    }

    public function download(string $name, string $label): Response
    {
        return $this->files->response('company/'.$name, 'application/octet-stream', $label.'.'.pathinfo($name, PATHINFO_EXTENSION));
    }

    public function remove(string $name): void
    {
        $this->files->delete('company/'.$name);
    }
}
