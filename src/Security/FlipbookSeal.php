<?php

declare(strict_types=1);

namespace DuncrowGmbh\Flipbert\Security;

use Doctrine\DBAL\Connection;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Proof that a flipbook's PDF was set through a licensed backend edit
 * (tl_flipbook.licenceSeal): an HMAC over the flipbook's ID, the PDF's file
 * reference and path, and the PDF's contents, keyed with this installation's
 * kernel.secret (APP_SECRET in .env.local - not in the database).
 *
 * While the licence is invalid, the website keeps showing existing flipbooks
 * - but only those whose seal still matches (FlipbookController,
 * FlipbookRowController). Pointing a flipbook at another PDF directly in the
 * database (tl_flipbook.pdf, tl_files.path) or swapping the file on disk
 * breaks the seal, and that flipbook disappears until the licence is valid
 * again.
 *
 * Limits, on purpose: whoever can read .env.local on the server can
 * compute seals too - no locally checkable proof can stop that (see
 * Licence/README.md, "local file-tamper check"). This stops edits through
 * the database and the file manager, not someone with full server access.
 *
 * Sealed: on every licensed save (tl_flipbook::sealFlipbook()), after every
 * successful licence check while valid (LicenceCheckController), and once
 * for all flipbooks that existed before seals did (FlipbookSealMigration).
 */
final class FlipbookSeal
{
    /** @var array<string, string> per request: "path|size|mtime" => sha256 */
    private array $fileHashes = [];

    public function __construct(
        private readonly Connection $connection,
        #[Autowire('%kernel.project_dir%')]
        private readonly string $projectDir,
        #[Autowire('%kernel.secret%')]
        private readonly string $secret,
    ) {
    }

    /**
     * @param array<string, mixed> $flipbook a tl_flipbook row (needs id, pdf, licenceSeal)
     */
    public function isIntact(array $flipbook): bool
    {
        $seal = (string) ($flipbook['licenceSeal'] ?? '');

        return '' !== $seal && hash_equals($this->compute((int) $flipbook['id'], $flipbook['pdf'] ?? null), $seal);
    }

    public function seal(int $flipbookId): void
    {
        $pdf = $this->connection->fetchOne('SELECT pdf FROM tl_flipbook WHERE id = ?', [$flipbookId]);

        if (false === $pdf) {
            return;
        }

        $this->connection->update('tl_flipbook', ['licenceSeal' => $this->compute($flipbookId, $pdf)], ['id' => $flipbookId]);
    }

    /**
     * Re-seals every flipbook whose seal doesn't match - only ever called
     * while the licence is valid, when any change is a licensed one (e.g. a
     * PDF replaced in the file manager).
     *
     * @param bool $onlyUnsealed only flipbooks without any seal yet
     */
    public function sealAll(bool $onlyUnsealed = false): void
    {
        $rows = $this->connection->fetchAllAssociative('SELECT id, pdf, licenceSeal FROM tl_flipbook'.($onlyUnsealed ? " WHERE licenceSeal = ''" : ''));

        foreach ($rows as $row) {
            if (!$this->isIntact($row)) {
                $this->connection->update('tl_flipbook', ['licenceSeal' => $this->compute((int) $row['id'], $row['pdf'])], ['id' => (int) $row['id']]);
            }
        }
    }

    private function compute(int $flipbookId, mixed $pdfUuid): string
    {
        $pdfUuid = \is_string($pdfUuid) ? $pdfUuid : '';
        $path = '' !== $pdfUuid ? (string) $this->connection->fetchOne('SELECT path FROM tl_files WHERE uuid = ?', [$pdfUuid]) : '';

        return hash_hmac('sha256', implode("\n", ['flipbert-seal-v1', $flipbookId, bin2hex($pdfUuid), $path, $this->fileHash($path)]), $this->secret);
    }

    private function fileHash(string $path): string
    {
        $file = $this->projectDir.'/'.$path;

        if ('' === $path || !is_file($file)) {
            return '';
        }

        $key = $path.'|'.filesize($file).'|'.filemtime($file);

        return $this->fileHashes[$key] ??= (string) hash_file('sha256', $file);
    }
}
