<?php

namespace Tests\Feature;

use App\Services\Storage\PageStorage;
use App\Services\Storage\StagingArea;
use Illuminate\Support\Facades\Storage;
use InvalidArgumentException;
use Tests\TestCase;

class StagingAreaTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake(PageStorage::DISK);
    }

    public function test_l_ouverture_cree_un_dossier_et_un_fichier_de_verrou(): void
    {
        $area = StagingArea::open();

        $this->assertDirectoryExists($area->path());
        $this->assertStringStartsWith(StagingArea::root(), $area->path());

        $meta = json_decode(file_get_contents($area->path().'/'.StagingArea::LOCK_FILE), true);
        $this->assertEqualsWithDelta(time(), $meta['created_at'], 5);

        $area->release();
    }

    public function test_la_liberation_supprime_le_dossier_et_peut_etre_repetee(): void
    {
        $area = StagingArea::open();
        file_put_contents($area->filePath('image.tmp'), 'x');

        $area->release();
        $area->release();

        $this->assertDirectoryDoesNotExist($area->path());
    }

    public function test_deux_imports_ont_deux_dossiers_distincts(): void
    {
        $a = StagingArea::open();
        $b = StagingArea::open();

        $this->assertNotSame($a->path(), $b->path());

        $a->release();
        $b->release();
    }

    public function test_les_noms_de_fichiers_dangereux_sont_refuses(): void
    {
        $area = StagingArea::open();

        foreach (['', '../x.jpg', 'a/b.jpg', '.lock', '.cache'] as $name) {
            try {
                $area->filePath($name);
                $this->fail("Le nom « {$name} » aurait dû être refusé.");
            } catch (InvalidArgumentException) {
                $this->addToAssertionCount(1);
            }
        }

        $area->release();
    }
}