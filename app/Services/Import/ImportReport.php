<?php

namespace App\Services\Import;

/**
 * Résultat d'un import : ce qui a été importé, et chaque fichier ignoré avec sa raison.
 */
final class ImportReport
{
    /** @var array<int, array{name: string, position: int}> */
    private array $imported = [];

    /** @var array<int, array{name: string, reason: string}> */
    private array $skipped = [];

    public function addImported(string $name, int $position): void
    {
        $this->imported[] = ['name' => $name, 'position' => $position];
    }

    public function addSkipped(string $name, string $reason): void
    {
        $this->skipped[] = ['name' => $name, 'reason' => $reason];
    }

    public function importedCount(): int
    {
        return count($this->imported);
    }

    public function skippedCount(): int
    {
        return count($this->skipped);
    }

    public function toArray(): array
    {
        return [
            'imported' => $this->imported,
            'skipped' => $this->skipped,
            'imported_count' => count($this->imported),
            'skipped_count' => count($this->skipped),
        ];
    }
}