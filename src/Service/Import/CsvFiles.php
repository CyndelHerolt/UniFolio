<?php

namespace App\Service\Import;

use Symfony\Component\HttpFoundation\File\UploadedFile;

class CsvFiles
{
    /** @param UploadedFile[] $files */
    public function read(array $files): array
    {
        if (!$files) {
            throw new \InvalidArgumentException('Sélectionnez au moins un fichier CSV.');
        }

        $result = [];
        foreach ($files as $file) {
            if (!$file instanceof UploadedFile || !$file->isValid() || $file->getSize() > 5 * 1024 * 1024) {
                throw new \InvalidArgumentException('Fichier invalide ou trop volumineux (5 Mo maximum).');
            }
            $filename = $file->getClientOriginalName();
            if (!preg_match('/\A([a-z_]+)\.csv\z/', $filename, $matches) || isset($result[$matches[1]])) {
                throw new \InvalidArgumentException('Nom de fichier CSV invalide ou présent plusieurs fois : ' . $filename);
            }
            $handle = fopen($file->getPathname(), 'rb');
            if ($handle === false) {
                throw new \InvalidArgumentException('Impossible de lire ' . $filename);
            }
            try {
                $header = fgetcsv($handle, 0, ';', '"', '');
                if (!$header || $header === [null]) {
                    throw new \InvalidArgumentException('En-tête manquant dans ' . $filename);
                }
                $header[0] = preg_replace('/^\xEF\xBB\xBF/', '', $header[0]);
                $header = array_map('trim', $header);
                if (count(array_unique($header)) !== count($header) || in_array('', $header, true)) {
                    throw new \InvalidArgumentException('En-tête invalide dans ' . $filename);
                }
                $rows = [];
                $line = 1;
                while (($row = fgetcsv($handle, 0, ';', '"', '')) !== false) {
                    ++$line;
                    if ($row === [null]) {
                        continue;
                    }
                    if (count($row) !== count($header)) {
                        throw new \InvalidArgumentException(sprintf('%s : nombre de colonnes incorrect à la ligne %d.', $filename, $line));
                    }
                    foreach ($row as $value) {
                        if (!mb_check_encoding($value, 'UTF-8')) {
                            throw new \InvalidArgumentException($filename . ' doit être encodé en UTF-8.');
                        }
                    }
                    $rows[] = array_combine($header, array_map('trim', $row));
                }
                $result[$matches[1]] = $rows;
            } finally {
                fclose($handle);
            }
        }
        return $result;
    }
}