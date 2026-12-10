<?php

namespace Tests\Concerns;

use ZipArchive;

trait BuildsZip
{
    /**
     * @param  array<string, string>  $entries  nom => contenu (un nom finissant par "/" crée un dossier)
     * @param  (callable(ZipArchive): void)|null  $configure
     */
    protected function zipBytes(array $entries, ?callable $configure = null): string
    {
        $path = tempnam(sys_get_temp_dir(), 'zip');
        $zip = new ZipArchive;

        $this->assertTrue($zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE));

        foreach ($entries as $name => $content) {
            if (str_ends_with((string) $name, '/')) {
                $this->assertTrue($zip->addEmptyDir(rtrim((string) $name, '/')));

                continue;
            }

            $this->assertTrue($zip->addFromString((string) $name, $content), "Entrée refusée par libzip : {$name}");
        }

        if ($configure !== null) {
            $configure($zip);
        }

        $this->assertTrue($zip->close());

        $bytes = (string) file_get_contents($path);
        @unlink($path);

        return $bytes;
    }
}