<?php

declare(strict_types=1);

namespace App\Fleet;

use App\Storage\PrivateFiles;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\Response;

final class VehiclePhotos
{
    public function __construct(private readonly PrivateFiles $files)
    {
    }

    public function save(UploadedFile $file): string
    {
        if (!$file->isValid() || $file->getSize() > 8 * 1024 * 1024) {
            throw new \InvalidArgumentException('Chaque photo doit faire 8 Mo maximum.');
        }

        $size = @getimagesize($file->getPathname());
        if ($size === false || !in_array($size[2], [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_WEBP], true) || $size[0] * $size[1] > 20_000_000) {
            throw new \InvalidArgumentException('Utilise des photos JPEG, PNG ou WebP de 20 mégapixels maximum.');
        }

        $bytes = file_get_contents($file->getPathname());
        $source = $bytes === false ? false : @imagecreatefromstring($bytes);
        if (!$source instanceof \GdImage) {
            throw new \InvalidArgumentException('Une photo ne peut pas être lue.');
        }

        $scale = min(1, 1440 / max($size[0], $size[1]));
        $photo = imagescale($source, max(1, (int) ($size[0] * $scale)), max(1, (int) ($size[1] * $scale)));
        if ($photo === false) {
            throw new \RuntimeException('Le traitement de la photo a échoué.');
        }

        $name = bin2hex(random_bytes(20)).'.webp';
        $temporary = tempnam(sys_get_temp_dir(), 'vehicle-photo-');
        if ($temporary === false) {
            throw new \RuntimeException('Le fichier temporaire de la photo ne peut pas être créé.');
        }

        try {
            if (!imagewebp($photo, $temporary, 82) || filesize($temporary) === 0) {
                throw new \RuntimeException('Impossible de compresser la photo.');
            }
            $this->files->put('vehicles/'.$name, $temporary, 'image/webp');
        } finally {
            unlink($temporary);
        }

        return $name;
    }

    public function response(string $name, bool $publicCache = false): Response
    {
        return $this->files->response('vehicles/'.$name, 'image/webp', publicCache: $publicCache);
    }

    public function remove(string $name): void
    {
        $this->files->delete('vehicles/'.$name);
    }
}
