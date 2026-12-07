<?php

declare(strict_types=1);

namespace DuncrowGmbh\Flipbert\Migration;

use Contao\CoreBundle\Migration\AbstractMigration;
use Contao\CoreBundle\Migration\MigrationResult;
use Doctrine\DBAL\Connection;
use DuncrowGmbh\Flipbert\Security\FlipbookSeal;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/**
 * Seals every flipbook that existed before seals did (FlipbookSeal), so
 * they keep showing on the website while a licence is invalid.
 *
 * Runs only ONCE per installation - remembered in a file next to the
 * licence state (system/config/dc_licence/, kept across deployments), not
 * in the database: otherwise emptying a seal in the database and running
 * the migrations again would seal a PDF changed by hand.
 */
class FlipbookSealMigration extends AbstractMigration
{
    private readonly string $markerFile;

    public function __construct(
        private readonly Connection $connection,
        private readonly FlipbookSeal $seal,
        #[Autowire('%kernel.project_dir%')]
        string $projectDir,
    ) {
        $this->markerFile = $projectDir.'/system/config/dc_licence/flipbook-seals-v1';
    }

    public function shouldRun(): bool
    {
        if (is_file($this->markerFile)) {
            return false;
        }

        $schemaManager = $this->connection->createSchemaManager();

        return $schemaManager->tablesExist(['tl_flipbook'])
            && isset($schemaManager->listTableColumns('tl_flipbook')['licenceseal']);
    }

    public function run(): MigrationResult
    {
        $this->seal->sealAll(true);

        if (!is_dir(\dirname($this->markerFile))) {
            mkdir(\dirname($this->markerFile), 0o775, true);
        }

        file_put_contents($this->markerFile, date('c'));

        return $this->createResult(true, 'Sealed the existing flipbooks (Flipbert licence).');
    }
}
