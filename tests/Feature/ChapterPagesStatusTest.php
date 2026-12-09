<?php

namespace Tests\Feature;

use App\Enums\ChapterStatus;
use App\Services\Storage\PageStorage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\Concerns\BuildsLibrary;
use Tests\TestCase;

class ChapterPagesStatusTest extends TestCase
{
    use BuildsLibrary, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake(PageStorage::DISK);
    }

    public function test_un_nouveau_chapitre_est_cree_et_modifiable(): void
    {
        $chapter = $this->makeChapter();

        $this->assertSame(ChapterStatus::Created, $chapter->fresh()->status);
        $this->assertTrue($chapter->canEditPages());
    }

    public function test_sans_page_le_statut_reste_cree(): void
    {
        $chapter = $this->makeChapter();

        $chapter->syncStatusWithPages();

        $this->assertSame(ChapterStatus::Created, $chapter->fresh()->status);
    }

    public function test_la_premiere_page_fait_passer_le_chapitre_a_importe(): void
    {
        $chapter = $this->makeChapter();
        $this->makePage($chapter, 1);

        $chapter->syncStatusWithPages();

        $this->assertSame(ChapterStatus::Imported, $chapter->fresh()->status);
        $this->assertTrue($chapter->canEditPages());
    }

    public function test_la_suppression_de_la_derniere_page_ramene_le_chapitre_a_cree(): void
    {
        $chapter = $this->makeChapter();
        $first = $this->makePage($chapter, 1);
        $second = $this->makePage($chapter, 2);
        $chapter->syncStatusWithPages();

        $first->delete();
        $chapter->syncStatusWithPages();
        $this->assertSame(ChapterStatus::Imported, $chapter->fresh()->status);

        $second->delete();
        $chapter->syncStatusWithPages();
        $this->assertSame(ChapterStatus::Created, $chapter->fresh()->status);
    }

    public function test_les_pages_ne_sont_plus_modifiables_si_le_statut_est_retire_de_la_configuration(): void
    {
        $chapter = $this->makeChapter();
        $chapter->status = ChapterStatus::Imported;
        $chapter->save();

        config(['scanlation.pages_editable_statuses' => ['created']]);

        $this->assertFalse($chapter->fresh()->canEditPages());
    }

    public function test_le_statut_importe_a_un_libelle(): void
    {
        $this->assertSame('Pages importées', ChapterStatus::Imported->label());
    }
}