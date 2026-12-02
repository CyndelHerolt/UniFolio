<?php

namespace App\Tests\Service\Import;

use App\Service\Import\CsvFiles;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\File\UploadedFile;

class CsvFilesTest extends TestCase
{
    public function testReadsCsv(): void
    {
        $file = new UploadedFile(__DIR__ . '/fixtures/valid.csv', 'departements.csv', null, null, true);
        self::assertSame(['departements' => [['id' => '1', 'libelle' => 'Science; lettres']]], (new CsvFiles())->read([$file]));
    }

    public function testRejectsWrongColumnCount(): void
    {
        $file = new UploadedFile(__DIR__ . '/fixtures/invalid.csv', 'departements.csv', null, null, true);
        $this->expectException(\InvalidArgumentException::class);
        (new CsvFiles())->read([$file]);
    }
}