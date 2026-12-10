<?php

namespace Tests\Feature;

use App\Models\Chapter;
use App\Services\Storage\PageStorage;
use App\Services\Storage\StorageAuditor;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\BuildsLibrary;
use Tests\TestCase;

class StorageAuditTest extends TestCase
{
    use BuildsLibrary, RefreshDatabase;

    private Chapter $chapter;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake(PageStorage::DISK);

        $this->chapter = $this->makeChapter();
    }

    /**
     * Dépose un fichier sur le disque simulé, avec éventuellement un âge donné en heures.
     */
    private function putFile(string $path, ?int $ageHours = null): void
    {
        $this->disk()->put($path, 'x');

        if ($ageHours !== null) {
            touch($this->disk()->path($path), time() - $ageHours * 3600);
        }
    }

    public function test_un_stockage_coherent_ne_signale_rien(): void
    {
        $page = $this->makeImagePage($this->chapter, 1, 'png', 10);
        $this->makeImagePage($this->chapter, 2, 'png', 50);

        // La miniature d'une page existante n'est pas un orphelin.
        $this->putFile(app(PageStorage::class)->thumbnailPath($page->path));

        $result = app(StorageAuditor::class)->audit();

        $this->assertSame([], $result['orphans']);
        $this->assertSame([], $result['missing']);
        $this->assertSame(3, $result['files_on_disk']);
        $this->assertSame(2, $result['pages_in_database']);

        $this->artisan('scanlation:storage-audit')
            ->expectsOutputToContain('Aucune incohérence')
            ->assertExitCode(0);
    }

    public function test_les_fichiers_et_miniatures_sans_page_sont_detectes_et_distingues(): void
    {
        $this->putFile('users/9/works/9/chapters/9/pages/inconnu.png');
        $this->putFile('users/9/works/9/chapters/9/thumbs/inconnu.jpg');

        $result = app(StorageAuditor::class)->audit();

        $this->assertCount(2, $result['orphans']);
        $this->assertEqualsCanonicalizing(['fichier', 'miniature'], array_column($result['orphans'], 'kind'));
    }

    public function test_une_page_sans_fichier_est_detectee(): void
    {
        $page = $this->makeImagePage($this->chapter, 1, 'png', 10);
        $this->disk()->delete($page->path);

        $result = app(StorageAuditor::class)->audit();

        $this->assertCount(1, $result['missing']);
        $this->assertSame($page->id, $result['missing'][0]['page_id']);
        $this->assertSame(1, $result['missing'][0]['position']);
        $this->assertSame($page->path, $result['missing'][0]['path']);
    }

    public function test_la_commande_renvoie_un_code_d_erreur_en_cas_d_incoherence(): void
    {
        $this->putFile('users/9/works/9/chapters/9/pages/inconnu.png');

        $this->artisan('scanlation:storage-audit')
            ->expectsOutputToContain('1 fichier(s) orphelin(s)')
            ->assertExitCode(1);

        $page = $this->makeImagePage($this->chapter, 1, 'png', 10);
        $this->disk()->delete($page->path);

        $this->artisan('scanlation:storage-audit')
            ->expectsOutputToContain('1 page(s) sans fichier')
            ->assertExitCode(1);
    }

    public function test_la_suppression_ne_touche_que_les_orphelins_assez_anciens(): void
    {
        $page = $this->makeImagePage($this->chapter, 1, 'png', 10);
        $this->putFile('users/9/works/9/chapters/9/pages/ancien.png', 48);
        $this->putFile('users/9/works/9/chapters/9/pages/recent.png', 0);

        // Le fichier récent reste orphelin : le code de sortie est donc 1.
        $this->artisan('scanlation:storage-audit', ['--delete-orphans' => true, '--force' => true])
            ->assertExitCode(1);

        $this->disk()->assertMissing('users/9/works/9/chapters/9/pages/ancien.png');
        $this->disk()->assertExists('users/9/works/9/chapters/9/pages/recent.png');
        $this->disk()->assertExists($page->path);
    }

    public function test_sans_confirmation_rien_n_est_supprime(): void
    {
        $this->putFile('users/9/works/9/chapters/9/pages/ancien.png', 48);
        $question = 'Supprimer 1 fichier(s) orphelin(s) de plus de 24 h ?';

        $this->artisan('scanlation:storage-audit', ['--delete-orphans' => true])
            ->expectsConfirmation($question, 'no')
            ->assertExitCode(1);

        $this->disk()->assertExists('users/9/works/9/chapters/9/pages/ancien.png');

        $this->artisan('scanlation:storage-audit', ['--delete-orphans' => true])
            ->expectsConfirmation($question, 'yes')
            ->assertExitCode(0);

        $this->disk()->assertMissing('users/9/works/9/chapters/9/pages/ancien.png');
    }

    public function test_les_fichiers_hors_de_l_arborescence_users_sont_ignores(): void
    {
        $this->putFile('_staging/abcdef/fichier.tmp');
        $this->putFile('autre/dossier/notes.txt');

        $result = app(StorageAuditor::class)->audit();

        $this->assertSame([], $result['orphans']);
        $this->assertSame(0, $result['files_on_disk']);
    }
}