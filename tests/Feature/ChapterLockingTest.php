<?php

namespace Tests\Feature;

use App\Exceptions\ImportException;
use App\Models\Chapter;
use App\Services\Pages\PageTransaction;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\BuildsLibrary;
use Tests\TestCase;

class ChapterLockingTest extends TestCase
{
    use BuildsLibrary, DatabaseTruncation;

    protected function setUp(): void
    {
        parent::setUp();

        // Seconde connexion vers la même base : c'est elle qui "occupe" le chapitre.
        $default = config('database.default');
        config(['database.connections.pgsql_second' => config("database.connections.{$default}")]);
    }

    protected function tearDown(): void
    {
        // Indispensable : un verrou resté ouvert bloquerait aussi la suite des tests.
        try {
            $second = DB::connection('pgsql_second');

            while ($second->transactionLevel() > 0) {
                $second->rollBack();
            }
        } finally {
            DB::purge('pgsql_second');

            // Ce test enregistre de vraies données (pas de transaction englobante). On les supprime
            // pour ne pas fausser les tests suivants. Supprimer les utilisateurs supprime aussi leurs
            // oeuvres, chapitres et pages (suppression en cascade).
            DB::table('users')->delete();

            parent::tearDown();
        }
    }

    public function test_le_verrou_d_un_chapitre_bloque_une_seconde_operation_puis_la_libere(): void
    {
        config(['scanlation.import.lock_timeout_seconds' => 1]);

        $chapter = $this->makeChapter();
        $other = $this->makeChapter($chapter->work, 2);
        $transaction = app(PageTransaction::class);

        // La seconde connexion verrouille le chapitre et garde son verrou.
        $second = DB::connection('pgsql_second');
        $second->beginTransaction();
        $second->table('chapters')->where('id', $chapter->id)->lockForUpdate()->first();

        // 1. Même chapitre : l'opération attend le délai, puis refuse avec le bon message.
        $start = microtime(true);

        try {
            $transaction->run($chapter, fn () => 'ne doit pas s\'exécuter');
            $this->fail('L\'opération aurait dû être bloquée par le verrou.');
        } catch (ImportException $e) {
            $this->assertSame(409, $e->httpStatus());
            $this->assertStringContainsString('Une autre opération est en cours', $e->getMessage());
        }

        $this->assertGreaterThanOrEqual(0.8, microtime(true) - $start, 'L\'opération n\'a pas attendu le délai.');

        // 2. Un autre chapitre n'est pas concerné : le verrou est propre à chaque chapitre.
        $result = $transaction->run($other, fn (Chapter $locked) => $locked->id);
        $this->assertSame($other->id, $result);

        // 3. Une fois le verrou libéré, l'opération réussit.
        $second->rollBack();

        $result = $transaction->run($chapter, fn (Chapter $locked) => $locked->id);
        $this->assertSame($chapter->id, $result);
    }
}