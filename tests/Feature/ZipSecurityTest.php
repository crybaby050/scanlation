<?php

namespace Tests\Feature;

use App\Models\Chapter;
use App\Models\Page;
use App\Models\User;
use App\Models\Work;
use App\Services\Storage\PageStorage;
use App\Services\Storage\StagingArea;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Tests\Concerns\BuildsLibrary;
use Tests\Concerns\BuildsZip;
use Tests\TestCase;
use ZipArchive;

class ZipSecurityTest extends TestCase
{
    use BuildsLibrary, BuildsZip, RefreshDatabase;

    private User $user;

    private Work $work;

    private Chapter $chapter;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake(PageStorage::DISK);

        $this->user = User::factory()->create();
        $this->work = $this->makeWork($this->user);
        $this->chapter = $this->makeChapter($this->work);
    }

    private function importZip(string $bytes)
    {
        return $this->actingAs($this->user)
            ->withHeaders(['Accept' => 'application/json'])
            ->post(
                "/works/{$this->work->id}/chapters/{$this->chapter->id}/pages/zip",
                ['archive' => UploadedFile::fake()->createWithContent('chapitre.zip', $bytes)]
            );
    }

    private function png(int $shade): string
    {
        return $this->imageBytes('png', 20, 20, $shade);
    }

    /**
     * Une archive refusée ne doit laisser AUCUNE trace : ni page, ni fichier, ni dossier temporaire.
     */
    private function assertNothingStored(string $context = ''): void
    {
        $this->assertSame(0, Page::count(), $context);

        $stored = array_values(array_filter(
            $this->disk()->allFiles(),
            fn (string $file) => str_starts_with($file, 'users/')
        ));
        $this->assertSame([], $stored, $context);

        $staging = array_filter(glob(StagingArea::root().'/*') ?: [], 'is_dir');
        $this->assertSame([], $staging, $context);
    }

    public function test_un_chemin_dangereux_fait_refuser_toute_l_archive(): void
    {
        $names = ['../evil.png', 'ok/../../evil.png', '/abs/evil.png', 'dir\\evil.png', 'C:\\evil.png'];

        foreach ($names as $name) {
            $zip = $this->zipBytes(['good.png' => $this->png(10), $name => $this->png(50)]);

            $response = $this->importZip($zip);

            $response->assertStatus(422);
            $this->assertStringContainsString('chemin dangereux', $response->json('message'), $name);
            $this->assertNothingStored($name);
        }
    }

    public function test_un_lien_symbolique_fait_refuser_toute_l_archive(): void
    {
        $zip = $this->zipBytes(
            ['good.png' => $this->png(10), 'link.png' => 'good.png'],
            function (ZipArchive $archive) {
                $archive->setExternalAttributesName('link.png', ZipArchive::OPSYS_UNIX, 0120777 << 16);
            }
        );

        $response = $this->importZip($zip);

        $response->assertStatus(422);
        $this->assertStringContainsString('lien symbolique', $response->json('message'));
        $this->assertNothingStored();
    }

    public function test_une_bombe_de_decompression_est_refusee(): void
    {
        $zip = $this->zipBytes(['good.png' => $this->png(10), 'bombe.png' => str_repeat("\0", 3 * 1024 * 1024)]);

        $response = $this->importZip($zip);

        $response->assertStatus(422);
        $this->assertStringContainsString('bombe de décompression', $response->json('message'));
        $this->assertNothingStored();
    }

    public function test_trop_d_entrees_font_refuser_l_archive(): void
    {
        config(['scanlation.import.zip.max_entries' => 3]);

        $zip = $this->zipBytes([
            'a.png' => $this->png(10),
            'b.png' => $this->png(50),
            'c.png' => $this->png(90),
            'd.png' => $this->png(130),
        ]);

        $response = $this->importZip($zip);

        $response->assertStatus(422);
        $this->assertStringContainsString('trop de fichiers', $response->json('message'));
        $this->assertNothingStored();
    }

    public function test_une_taille_totale_excessive_fait_refuser_l_archive(): void
    {
        config(['scanlation.import.zip.max_total_mb' => 0]);

        $response = $this->importZip($this->zipBytes(['a.png' => $this->png(10)]));

        $response->assertStatus(422);
        $this->assertStringContainsString('taille totale', $response->json('message'));
        $this->assertNothingStored();
    }

    public function test_une_entree_altérée_est_detectee_par_le_controle_d_integrite(): void
    {
        $png = $this->imageBytes('png', 40, 40, 77);

        // Entrée stockée sans compression : ses octets apparaissent tels quels dans l'archive.
        $zip = $this->zipBytes(['a.png' => $png], function (ZipArchive $archive) {
            $archive->setCompressionName('a.png', ZipArchive::CM_STORE);
        });

        $position = strpos($zip, $png);
        $this->assertNotFalse($position);

        // On altère un octet à l'intérieur de l'image : la taille ne change pas, le CRC si.
        $zip[$position + 30] = chr(ord($zip[$position + 30]) ^ 0xFF);

        $response = $this->importZip($zip);

        $response->assertStatus(422);
        $this->assertStringContainsString('corrompue', $response->json('message'));
        $this->assertNothingStored();
    }

    public function test_une_archive_chiffree_est_refusee(): void
    {
        if (! defined('ZipArchive::EM_AES_256')) {
            $this->markTestSkipped('Le chiffrement n\'est pas disponible dans cette version de libzip.');
        }

        $zip = $this->zipBytes(['secret.png' => $this->png(10)], function (ZipArchive $archive) {
            if (! $archive->setEncryptionName('secret.png', ZipArchive::EM_AES_256, 'mot-de-passe')) {
                throw new RuntimeException('Chiffrement non pris en charge par cette installation.');
            }
        });

        $response = $this->importZip($zip);

        $response->assertStatus(422);
        $this->assertStringContainsString('chiffrée', $response->json('message'));
        $this->assertNothingStored();
    }

    public function test_une_archive_tronquee_est_refusee(): void
    {
        $zip = $this->zipBytes([
            'a.png' => $this->png(10),
            'b.png' => $this->png(50),
            'c.png' => $this->png(90),
        ]);

        $this->importZip(substr($zip, 0, (int) (strlen($zip) * 0.6)))->assertStatus(422);

        $this->assertNothingStored();
    }

    public function test_les_noms_d_entrees_ne_servent_jamais_de_chemin_de_stockage(): void
    {
        $zip = $this->zipBytes([
            'sous/dossier/profond/image.png' => $this->png(10),
            'nom avec espaces é.png' => $this->png(50),
        ]);

        $this->importZip($zip)->assertOk()->assertJsonPath('imported_count', 2);

        foreach ($this->chapter->pages()->get() as $page) {
            $this->assertMatchesRegularExpression('#/pages/[0-9a-f-]{36}\.png$#', $page->path);
            $this->assertStringNotContainsString('profond', $page->path);
            $this->assertStringNotContainsString('espaces', $page->path);
        }

        $this->assertEqualsCanonicalizing(
            ['image.png', 'nom avec espaces é.png'],
            $this->chapter->pages()->pluck('original_name')->all()
        );
    }
}