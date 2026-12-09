<?php

namespace Tests\Feature;

use App\Services\Storage\PageStorage;
use App\Services\Storage\StagingArea;
use App\Services\Storage\StagingState;
use App\Services\Storage\StagingSweeper;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class StagingSweeperTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake(PageStorage::DISK);
    }

    private function sweep(bool $dryRun = false, bool $now = false): ?array
    {
        return app(StagingSweeper::class)->sweep($dryRun, $now);
    }

    /**
     * Fabrique un dossier temporaire "orphelin" (sans processus propriétaire).
     */
    private function orphanDir(?int $createdAt): string
    {
        $path = StagingArea::root().DIRECTORY_SEPARATOR.bin2hex(random_bytes(16));
        mkdir($path, 0775, true);
        file_put_contents($path.'/image.tmp', 'x');

        if ($createdAt !== null) {
            file_put_contents(
                $path.'/'.StagingArea::LOCK_FILE,
                json_encode(['created_at' => $createdAt, 'pid' => 0])
            );
        }

        return $path;
    }

    private function entry(?array $entries, string $path): array
    {
        foreach ($entries ?? [] as $entry) {
            if ($entry['name'] === basename($path)) {
                return $entry;
            }
        }

        $this->fail('Dossier absent du rapport : '.basename($path));
    }

    public function test_un_import_actif_n_est_jamais_supprime_meme_tres_ancien(): void
    {
        $area = StagingArea::open();

        // On fait croire que le dossier a 10 heures, alors que l'import détient son verrou.
        file_put_contents(
            $area->path().'/'.StagingArea::LOCK_FILE,
            json_encode(['created_at' => time() - 10 * 3600, 'pid' => 1])
        );

        $entry = $this->entry($this->sweep(false, true), $area->path());

        $this->assertSame(StagingState::Active, $entry['state']);
        $this->assertFalse($entry['deleted']);
        $this->assertDirectoryExists($area->path());

        $area->release();
        $this->assertDirectoryDoesNotExist($area->path());
    }

    public function test_un_dossier_recent_est_en_creation_et_jamais_supprime(): void
    {
        $path = $this->orphanDir(time() - 60);

        $entry = $this->entry($this->sweep(false, true), $path);

        $this->assertSame(StagingState::Creating, $entry['state']);
        $this->assertFalse($entry['deleted']);
        $this->assertDirectoryExists($path);
    }

    public function test_un_dossier_abandonne_est_conserve_jusqu_a_son_expiration(): void
    {
        $path = $this->orphanDir(time() - 10 * 60);

        $entry = $this->entry($this->sweep(), $path);

        $this->assertSame(StagingState::Abandoned, $entry['state']);
        $this->assertFalse($entry['deleted']);
        $this->assertDirectoryExists($path);
    }

    public function test_l_option_now_supprime_un_dossier_abandonne(): void
    {
        $path = $this->orphanDir(time() - 10 * 60);

        $entry = $this->entry($this->sweep(false, true), $path);

        $this->assertSame(StagingState::Abandoned, $entry['state']);
        $this->assertTrue($entry['deleted']);
        $this->assertDirectoryDoesNotExist($path);
    }

    public function test_un_dossier_expire_est_supprime(): void
    {
        $path = $this->orphanDir(time() - 3 * 3600);

        $entry = $this->entry($this->sweep(), $path);

        $this->assertSame(StagingState::Expired, $entry['state']);
        $this->assertTrue($entry['deleted']);
        $this->assertDirectoryDoesNotExist($path);
    }

    public function test_le_mode_simulation_ne_supprime_rien(): void
    {
        $path = $this->orphanDir(time() - 3 * 3600);

        $entry = $this->entry($this->sweep(true), $path);

        $this->assertSame(StagingState::Expired, $entry['state']);
        $this->assertFalse($entry['deleted']);
        $this->assertDirectoryExists($path);
    }

    public function test_sans_fichier_de_verrou_l_age_du_dossier_decide(): void
    {
        $old = $this->orphanDir(null);
        touch($old, time() - 3 * 3600);

        $recent = $this->orphanDir(null);

        $entries = $this->sweep();

        $this->assertSame(StagingState::Expired, $this->entry($entries, $old)['state']);
        $this->assertDirectoryDoesNotExist($old);
        $this->assertSame(StagingState::Creating, $this->entry($entries, $recent)['state']);
        $this->assertDirectoryExists($recent);
    }

    public function test_les_elements_etrangers_au_dossier_temporaire_sont_ignores(): void
    {
        $root = StagingArea::root();
        mkdir($root.'/garder-moi', 0775, true);
        file_put_contents($root.'/notes.txt', 'x');

        $entries = $this->sweep(false, true);

        $this->assertSame([], $entries);
        $this->assertDirectoryExists($root.'/garder-moi');
        $this->assertFileExists($root.'/notes.txt');
    }

    public function test_un_balayage_deja_en_cours_empeche_le_suivant(): void
    {
        $root = StagingArea::root();

        if (! is_dir($root)) {
            mkdir($root, 0775, true);
        }

        $handle = fopen($root.'/'.StagingSweeper::SWEEP_LOCK, 'c');
        flock($handle, LOCK_EX | LOCK_NB);

        $this->assertNull($this->sweep());

        flock($handle, LOCK_UN);
        fclose($handle);

        $this->assertIsArray($this->sweep());
    }

    public function test_la_commande_supprime_les_dossiers_expires_et_respecte_les_actifs(): void
    {
        $expired = $this->orphanDir(time() - 3 * 3600);
        $active = StagingArea::open();
        file_put_contents(
            $active->path().'/'.StagingArea::LOCK_FILE,
            json_encode(['created_at' => time() - 10 * 3600, 'pid' => 1])
        );

        $this->artisan('scanlation:purge-staging')->assertExitCode(0);

        $this->assertDirectoryDoesNotExist($expired);
        $this->assertDirectoryExists($active->path());

        $active->release();
    }

    public function test_la_commande_signale_l_absence_de_dossier_temporaire(): void
    {
        $this->artisan('scanlation:purge-staging')
            ->expectsOutputToContain('Aucun dossier temporaire')
            ->assertExitCode(0);
    }
}