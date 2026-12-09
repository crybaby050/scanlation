<?php

namespace Tests\Feature;

use App\Exceptions\ImportException;
use App\Services\Imaging\ImageInspector;
use Tests\Concerns\BuildsLibrary;
use Tests\TestCase;

class ImageInspectorTest extends TestCase
{
    use BuildsLibrary;

    /** @var array<int, string> */
    private array $files = [];

    protected function tearDown(): void
    {
        foreach ($this->files as $file) {
            @unlink($file);
        }

        parent::tearDown();
    }

    private function file(string $bytes): string
    {
        $path = tempnam(sys_get_temp_dir(), 'img');
        file_put_contents($path, $bytes);
        $this->files[] = $path;

        return $path;
    }

    private function inspect(string $bytes): array
    {
        return app(ImageInspector::class)->inspect($this->file($bytes));
    }

    private function assertRefused(string $bytes, string $expectedFragment): void
    {
        try {
            $this->inspect($bytes);
            $this->fail('Le fichier aurait dû être refusé.');
        } catch (ImportException $e) {
            $this->assertStringContainsString($expectedFragment, $e->getMessage());
        }
    }

    public function test_les_trois_formats_autorises_sont_reconnus_par_leur_contenu(): void
    {
        $expected = [
            'jpg' => ['image/jpeg', 'jpg'],
            'png' => ['image/png', 'png'],
            'webp' => ['image/webp', 'webp'],
        ];

        foreach ($expected as $format => [$mime, $extension]) {
            $info = $this->inspect($this->imageBytes($format, 30, 50, 80));

            $this->assertSame($mime, $info['mime']);
            $this->assertSame($extension, $info['extension']);
            $this->assertSame(30, $info['width']);
            $this->assertSame(50, $info['height']);
            $this->assertSame(64, strlen($info['sha256']));
        }
    }

    public function test_deux_images_identiques_ont_la_meme_empreinte_et_deux_differentes_non(): void
    {
        $a = $this->inspect($this->imageBytes('png', 20, 20, 10));
        $b = $this->inspect($this->imageBytes('png', 20, 20, 10));
        $c = $this->inspect($this->imageBytes('png', 20, 20, 90));

        $this->assertSame($a['sha256'], $b['sha256']);
        $this->assertNotSame($a['sha256'], $c['sha256']);
    }

    public function test_un_gif_est_refuse(): void
    {
        $this->assertRefused($this->imageBytes('gif'), 'Format non pris en charge');
    }

    public function test_un_texte_ou_un_svg_est_refuse_quel_que_soit_son_nom(): void
    {
        $this->assertRefused('ceci n\'est pas une image', 'Format non pris en charge');
        $this->assertRefused('<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>', 'Format non pris en charge');
    }

    public function test_un_fichier_vide_est_refuse(): void
    {
        $this->assertRefused('', 'Fichier vide');
    }

    public function test_un_fichier_trop_volumineux_est_refuse(): void
    {
        config(['scanlation.import.max_image_kb' => 1]);

        // Octets ajoutés après la fin du PNG : toujours une image valide, mais plus lourde que 1 Ko.
        $this->assertRefused($this->imageBytes('png').str_repeat('x', 2048), 'trop volumineux');
    }

    public function test_des_dimensions_excessives_sont_refusees(): void
    {
        config(['scanlation.import.max_width' => 50]);
        $this->assertRefused($this->imageBytes('png', 100, 10), 'Dimensions trop grandes');

        config(['scanlation.import.max_width' => 6000, 'scanlation.import.max_height' => 50]);
        $this->assertRefused($this->imageBytes('png', 10, 100), 'Dimensions trop grandes');
    }

    public function test_un_fichier_inexistant_est_refuse(): void
    {
        $this->expectException(ImportException::class);

        app(ImageInspector::class)->inspect('/chemin/inexistant.png');
    }
}