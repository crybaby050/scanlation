<?php

namespace Tests\Feature;

use App\Services\Imaging\MemoryBudget;
use App\Services\Imaging\ThumbnailGenerator;
use App\Services\Storage\PageStorage;
use App\Services\Storage\StagingArea;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\BuildsLibrary;
use Tests\TestCase;

class ThumbnailGeneratorTest extends TestCase
{
    use BuildsLibrary, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake(PageStorage::DISK);
    }

    /**
     * Générateur dont la mémoire disponible est imposée (null = illimitée).
     */
    private function generatorWithAvailable(?int $available): ThumbnailGenerator
    {
        $budget = new class($available) extends MemoryBudget
        {
            public function __construct(private ?int $available)
            {
            }

            public function availableBytes(): ?int
            {
                return $this->available;
            }
        };

        return new ThumbnailGenerator($budget, app(PageStorage::class));
    }

    /** @return array<int, string> */
    private function stagingDirectories(): array
    {
        return array_filter(glob(StagingArea::root().'/*') ?: [], 'is_dir');
    }

    public function test_les_valeurs_de_memoire_sont_converties_en_octets(): void
    {
        $budget = new MemoryBudget;

        $this->assertSame(134217728, $budget->parse('128M'));
        $this->assertSame(134217728, $budget->parse('128m'));
        $this->assertSame(1073741824, $budget->parse('1G'));
        $this->assertSame(524288, $budget->parse('512K'));
        $this->assertSame(2048, $budget->parse('2048'));
        $this->assertNull($budget->parse('-1'));
        $this->assertNull($budget->parse('0'));
        $this->assertNull($budget->parse(''));
        $this->assertNull($budget->parse('illimitee'));
    }

    public function test_la_memoire_disponible_est_nulle_quand_la_limite_est_illimitee_et_bornee_sinon(): void
    {
        $illimitee = new class extends MemoryBudget
        {
            public function limitBytes(): ?int
            {
                return null;
            }
        };
        $this->assertNull($illimitee->availableBytes());

        $bornee = new class extends MemoryBudget
        {
            public function limitBytes(): ?int
            {
                return 512 * 1024 * 1024;
            }
        };
        $this->assertGreaterThan(0, $bornee->availableBytes());
        $this->assertLessThanOrEqual(512 * 1024 * 1024, $bornee->availableBytes());
    }

    public function test_l_estimation_suit_la_formule_largeur_hauteur_quatre_marge(): void
    {
        $this->assertSame(72000, $this->generatorWithAvailable(null)->estimateBytes(100, 100));
    }

    public function test_avec_une_memoire_illimitee_seul_le_plafond_absolu_s_applique(): void
    {
        $generator = $this->generatorWithAvailable(null);

        $this->assertTrue($generator->canGenerate(1000, 1000));
        $this->assertTrue($generator->canGenerate(4000, 4000));   // environ 115 Mo, sous le plafond de 128 Mo
        $this->assertFalse($generator->canGenerate(5000, 5000));  // environ 180 Mo
    }

    public function test_la_memoire_restante_limite_encore_plus_que_le_plafond(): void
    {
        // 10 Mo disponibles x 0,5 = 5 Mo acceptés.
        $generator = $this->generatorWithAvailable(10 * 1024 * 1024);

        $this->assertTrue($generator->canGenerate(100, 100));      // 72 Ko
        $this->assertFalse($generator->canGenerate(1000, 1000));   // 7,2 Mo
    }

    public function test_un_plafond_nul_interdit_toute_generation(): void
    {
        config(['scanlation.thumbnail.max_memory_mb' => 0]);

        $this->assertFalse($this->generatorWithAvailable(null)->canGenerate(10, 10));
    }

    public function test_une_miniature_jpeg_de_400_px_est_creee_puis_reutilisee(): void
    {
        $chapter = $this->makeChapter();
        $page = $this->makeImagePage($chapter, 1, 'png', 10, 800, 1200);
        $storage = app(PageStorage::class);
        $generator = app(ThumbnailGenerator::class);

        $path = $generator->pathFor($page);

        $this->assertSame($storage->thumbnailPath($page->path), $path);
        $this->disk()->assertExists($path);

        $info = getimagesizefromstring($this->disk()->get($path));
        $this->assertSame(400, $info[0]);
        $this->assertSame(600, $info[1]);
        $this->assertSame(IMAGETYPE_JPEG, $info[2]);
        $this->assertSame([], $this->stagingDirectories());

        // Deuxième appel : même chemin, le fichier existant est conservé tel quel.
        $this->disk()->put($path, 'contenu-modifie');
        $this->assertSame($path, $generator->pathFor($page));
        $this->assertSame('contenu-modifie', $this->disk()->get($path));
    }

    public function test_une_petite_image_n_est_jamais_agrandie(): void
    {
        $page = $this->makeImagePage($this->makeChapter(), 1, 'png', 10, 100, 150);

        $path = app(ThumbnailGenerator::class)->pathFor($page);

        $info = getimagesizefromstring($this->disk()->get($path));
        $this->assertSame(100, $info[0]);
        $this->assertSame(150, $info[1]);
    }

    public function test_les_trois_formats_donnent_une_miniature_jpeg(): void
    {
        $chapter = $this->makeChapter();

        foreach (['jpg', 'png', 'webp'] as $index => $format) {
            $page = $this->makeImagePage($chapter, $index + 1, $format, 10 + $index * 40, 500, 300);

            $path = app(ThumbnailGenerator::class)->pathFor($page);

            $info = getimagesizefromstring($this->disk()->get($path));
            $this->assertSame(400, $info[0], $format);
            $this->assertSame(240, $info[1], $format);
            $this->assertSame(IMAGETYPE_JPEG, $info[2], $format);
        }
    }

    public function test_repli_sur_l_original_quand_la_memoire_ne_le_permet_pas(): void
    {
        config(['scanlation.thumbnail.max_memory_mb' => 0]);

        $page = $this->makeImagePage($this->makeChapter(), 1, 'png', 10, 800, 1200);
        $generator = app(ThumbnailGenerator::class);

        $this->assertSame($page->path, $generator->pathFor($page));
        $this->disk()->assertMissing(app(PageStorage::class)->thumbnailPath($page->path));
        $this->assertSame([], $this->stagingDirectories());
    }

    public function test_repli_sur_l_original_quand_l_image_est_illisible(): void
    {
        $page = $this->makeImagePage($this->makeChapter(), 1, 'png', 10, 100, 100);
        $this->disk()->put($page->path, 'contenu corrompu');

        $path = app(ThumbnailGenerator::class)->pathFor($page);

        $this->assertSame($page->path, $path);
        $this->disk()->assertMissing(app(PageStorage::class)->thumbnailPath($page->path));
        $this->assertSame([], $this->stagingDirectories());
    }
}