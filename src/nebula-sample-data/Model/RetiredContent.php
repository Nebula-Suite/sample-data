<?php

declare(strict_types=1);

namespace Nebula\SampleData\Model;

use Magento\Framework\App\ResourceConnection;
use Nebula\Seed\Model\Tracking\EntityTracker;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * Install phase that removes CMS pages an older sample version seeded and this one no longer ships,
 * so a re-run does not leave them next to their replacement. Only pages the seed tracker holds are
 * removed; a page a merchant created under the same identifier stays.
 */
class RetiredContent
{
    /** @var array<string, string> retired page identifier => path whose redirect target moved on */
    private const PAGES = ['contact-us' => 'contact'];

    /**
     * @param ResourceConnection $resource
     */
    public function __construct(private readonly ResourceConnection $resource)
    {
    }

    /**
     * @param OutputInterface $output
     * @return int number of pages removed
     */
    public function apply(OutputInterface $output): int
    {
        $connection = $this->resource->getConnection();
        $tracker = $this->resource->getTableName(EntityTracker::TABLE);
        $removed = 0;
        foreach (self::PAGES as $identifier => $replacement) {
            $pageIds = $connection->fetchCol(
                $connection->select()->from($tracker, 'entity_id')
                    ->where('profile = ?', ProfileMaterializer::PROFILE)
                    ->where('entity_type = ?', EntityTracker::TYPE_CMS_PAGE)
                    ->where($connection->quoteInto('natural_key = ?', $identifier)
                        . ' OR ' . $connection->quoteInto('natural_key LIKE ?', $identifier . ':%'))
            );
            if ($pageIds === []) {
                continue;
            }
            $connection->delete($this->resource->getTableName('cms_page'), ['page_id IN (?)' => $pageIds, 'identifier = ?' => $identifier]);
            $connection->delete($tracker, [
                'profile = ?' => ProfileMaterializer::PROFILE,
                'entity_type = ?' => EntityTracker::TYPE_CMS_PAGE,
                'entity_id IN (?)' => $pageIds,
            ]);
            $connection->delete($this->resource->getTableName('url_rewrite'), [
                'entity_type = ?' => 'cms-page',
                'request_path = ?' => $identifier,
            ]);
            $connection->update(
                $this->resource->getTableName('url_rewrite'),
                ['target_path' => $replacement],
                ['entity_type = ?' => 'custom', 'target_path = ?' => $identifier]
            );
            $removed += count($pageIds);
            $output->writeln(sprintf('  Retired page "%s" (%d rows); links now go to "%s".', $identifier, count($pageIds), $replacement));
        }

        return $removed;
    }
}
